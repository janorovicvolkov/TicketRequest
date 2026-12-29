<?php
namespace MediaWiki\Extension\TicketRequest;
use MediaWiki\Exception\PermissionsError;
use MediaWiki\Html\Html;
use MediaWiki\MediaWikiServices;
use SpecialPage;

class SpecialTicketRequest extends SpecialPage {
	public function __construct() {
		parent::__construct( 'TicketRequest' );
	}

	/** @inheritDoc */
	public function getRestriction(): string {
		return '';
	}

	/** @inheritDoc */
	public function userCanExecute( \User $user ): bool {
		return $user->isRegistered() &&
			(bool)TicketRequestPermissions::getCreatableCategories( $user );
	}

	protected function displayRestrictionError() {
		throw new PermissionsError( null, [ 'ticketrequest-permission-denied' ] );
	}

	/** @inheritDoc */
	public function execute( $subPage ): void {
		parent::execute( $subPage );
		$this->getOutput()->addModuleStyles( 'ext.ticketrequest.styles' );
		$this->getOutput()->addModules( 'ext.ticketrequest.confirm' );
		$this->getOutput()->setPageTitle( $this->msg( 'ticketrequest-title' )->text() );
		$request = $this->getRequest();
		$user = $this->getUser();
		$errors = [];
		$ticketPublicId = null;
		if ( $request->wasPosted() ) {
			if ( !$user->matchEditToken( $request->getVal( 'token', '' ) ) ) {
				$errors[] = $this->msg( 'ticketrequest-error-token' )->escaped();
			} else {
				$category = $request->getVal( 'category', '' );
				$subject = trim( $request->getText( 'subject', '' ) );
				$details = trim( $request->getText( 'details', '' ) );
				if (
					!in_array( $category, TicketRequestPermissions::getCreatableCategories( $user ), true )
				) {
					$errors[] = $this->msg( 'ticketrequest-error-category' )->escaped();
				}
				if ( $subject === '' || mb_strlen( $subject, 'UTF-8' ) > 255 ) {
					$errors[] = $this->msg( 'ticketrequest-error-subject' )->escaped();
				}
				if ( $details === '' || mb_strlen( $details, 'UTF-8' ) > 20000 ) {
					$errors[] = $this->msg( 'ticketrequest-error-details' )->escaped();
				}
				if ( !$errors ) {
					$services = MediaWikiServices::getInstance();
					$db = $services->getDBLoadBalancerFactory()->getPrimaryDatabase();
					$lockManager = $services->getLockManager();
					$lockKey = 'ticketrequest-submit-' . $user->getId();
					if ( !$lockManager->lockKey( $lockKey, 5 ) ) {
						$errors[] = $this->msg( 'ticketrequest-submit-busy' )->escaped();
					} else {
						try {
							$timestamp = time();
							$limitError = $this->getSubmissionLimitError(
								$db,
								$user->getId(),
								$timestamp
							);
							if ( $limitError !== null ) {
								$errors[] = $this->msg( $limitError )->escaped();
							} else {
								$monthLockKey = 'ticketrequest-public-id-' . gmdate( 'Ym', $timestamp );
								if ( !$lockManager->lockKey( $monthLockKey, 5 ) ) {
									$errors[] = $this->msg( 'ticketrequest-submit-busy' )->escaped();
								} else {
									try {
										$ticketPublicId = $this->getNextTicketPublicId( $db, $timestamp );
										if ( $ticketPublicId === null ) {
											$errors[] = $this->msg(
												'ticketrequest-submit-monthly-id-limit'
											)->escaped();
										} else {
											$now = wfTimestamp( TS_MW, $timestamp );
											$db->startAtomic( __METHOD__, $db::ATOMIC_CANCELABLE );
											try {
												$db->insert(
													'ticketrequest',
													[
														'tr_public_id' => $ticketPublicId,
														'tr_user' => $user->getId(),
														'tr_category' => $category,
														'tr_subject' => $subject,
														'tr_details' => $details,
														'tr_status' => 'open',
														'tr_created' => $now,
														'tr_updated' => $now,
													],
													__METHOD__
												);
												$ticketDbId = $db->insertId();
												$db->insert(
													'ticketrequest_log',
													[
														'trl_ticket' => $ticketDbId,
														'trl_user' => $user->getId(),
														'trl_action' => 'ticket-created',
														'trl_old_status' => null,
														'trl_new_status' => 'open',
														'trl_comment' => null,
														'trl_created' => $now,
													],
													__METHOD__
												);
												$db->endAtomic( __METHOD__ );
											} catch ( \Throwable $exception ) {
												$db->cancelAtomic( __METHOD__ );
												throw $exception;
											}
										}
									} finally {
										$lockManager->unlockKey( $monthLockKey );
									}
								}
							}
						} finally {
							$lockManager->unlockKey( $lockKey );
						}
					}
				}
			}
		}
		if ( $ticketPublicId !== null ) {
			$this->getOutput()->addHTML(
				$this->renderSubmissionConfirmation( $ticketPublicId )
			);
			return;
		}
		foreach ( $errors as $error ) {
			$this->getOutput()->addHTML(
				Html::errorBox( $error )
			);
		}
		$this->getOutput()->addHTML(
			TicketRequestUi::notice(
				$this->msg( 'ticketrequest-submit-notice-title' )->text(),
				[
					implode( ' ', [
						$this->msg( 'ticketrequest-submit-notice-intro' )->text(),
						$this->msg( 'ticketrequest-submit-notice-guidance' )->text(),
						$this->msg( 'ticketrequest-submit-notice-limits' )->text(),
						$this->msg( 'ticketrequest-submit-notice-review' )->text(),
					] ),
				]
			)
		);
		$this->getOutput()->addHTML( $this->buildForm( $request->wasPosted() ) );
	}

	private function getSubmissionLimitError( $db, int $userId, int $timestamp ): ?string {
		$limits = [
			[ 3600, 1, 'ticketrequest-submit-limit-hour' ],
			[ 86400, 5, 'ticketrequest-submit-limit-day' ],
			[ 604800, 35, 'ticketrequest-submit-limit-week' ],
		];
		foreach ( $limits as [ $window, $maximum, $message ] ) {
			$count = (int)$db->selectField(
				'ticketrequest',
				'COUNT(*)',
				[
					'tr_user' => $userId,
					'tr_created > ' . $db->addQuotes(
						wfTimestamp( TS_MW, $timestamp - $window )
					),
				],
				__METHOD__
			);
			if ( $count >= $maximum ) {
				return $message;
			}
		}
		return null;
	}

	private function getNextTicketPublicId( $db, int $timestamp ): ?string {
		$month = gmdate( 'Ym', $timestamp );
		$lastPublicId = $db->selectField(
			'ticketrequest',
			'MAX(tr_public_id)',
			[
				'tr_public_id >= ' . $db->addQuotes( $month . '000000' ),
				'tr_public_id <= ' . $db->addQuotes( $month . '999999' ),
			],
			__METHOD__
		);
		$sequence = $lastPublicId === null || $lastPublicId === false
			? 1
			: (int)substr( (string)$lastPublicId, 6, 6 ) + 1;
		if ( $sequence > 999999 ) {
			return null;
		}
		return TicketRequestUi::newTicketId( $timestamp, $sequence );
	}

	private function renderSubmissionConfirmation( string $ticketPublicId ): string {
		$checkTitle = \SpecialPage::getTitleFor( 'TicketCheck' );
		$checkLink = Html::element(
			'a',
			[ 'href' => $checkTitle->getLocalURL( [ 'ticket_id' => $ticketPublicId ] ) ],
			$this->msg( 'ticketrequest-check-ticket' )->text()
		);
		$ticketId = Html::rawElement(
			'div',
			[ 'class' => 'ticketrequest-submitted-ticket-id' ],
			Html::element(
				'span',
				[ 'class' => 'ticketrequest-submitted-ticket-id-label' ],
				$this->msg( 'ticketrequest-check-id-label' )->text()
			) .
			Html::element(
				'code',
				[ 'class' => 'ticketrequest-submitted-ticket-id-value' ],
				$ticketPublicId
			)
		);
		return Html::rawElement(
			'div',
			[ 'class' => 'successbox' ],
			Html::element( 'p', [], $this->msg( 'ticketrequest-submitted' )->text() ) .
			$ticketId .
			Html::element( 'p', [], $this->msg( 'ticketrequest-submitted-id' )->text() ) .
			Html::rawElement( 'p', [], $checkLink )
		);
	}

	private function buildForm( bool $preserveInput ): string {
		$request = $this->getRequest();
		$selectedCategory = $preserveInput ? $request->getVal( 'category', '' ) : '';
		$categoryOptions = Html::element(
			'option',
			[ 'value' => '' ],
			$this->msg( 'ticketrequest-category-placeholder' )->text()
		);
		foreach ( TicketRequestPermissions::getCreatableCategories( $this->getUser() ) as $category ) {
			$categoryOptions .= Html::element(
				'option',
				[
					'value' => $category,
					'selected' => $category === $selectedCategory,
				],
				$this->msg( 'ticketrequest-category-' . $category )->text()
			);
		}
		$token = Html::hidden( 'token', $this->getUser()->getEditToken() );
		$category = Html::rawElement(
			'select',
			[
				'name' => 'category',
				'required' => true,
				'id' => 'ticketrequest-category',
				'class' => 'ticketrequest-input',
			],
			$categoryOptions
		);
		$subject = Html::input(
			'subject',
			$preserveInput ? $request->getText( 'subject', '' ) : '',
			'text',
			[
				'id' => 'ticketrequest-subject',
				'maxlength' => 255,
				'required' => true,
				'class' => 'ticketrequest-input',
			]
		);
		$details = Html::element(
			'textarea',
			[
				'name' => 'details',
				'id' => 'ticketrequest-details',
				'rows' => 10,
				'maxlength' => 20000,
				'required' => true,
				'class' => 'ticketrequest-input',
			],
			$preserveInput ? $request->getText( 'details', '' ) : ''
		);
		$submit = Html::element(
			'button',
			[ 'type' => 'submit', 'class' => 'mw-ui-button mw-ui-progressive' ],
			$this->msg( 'ticketrequest-submit' )->text()
		);
		return Html::rawElement(
			'form',
			[
				'method' => 'post',
				'action' => $this->getPageTitle()->getLocalURL(),
				'class' => 'ticketrequest-form ticketrequest-confirm-form',
				'data-confirm-title' => $this->msg( 'ticketrequest-confirm-submit-title' )->text(),
			],
			$token .
			Html::rawElement(
				'div',
				[ 'class' => 'ticketrequest-field' ],
				Html::rawElement( 'label', [
					'for' => 'ticketrequest-category',
					'class' => 'ticketrequest-label',
				],
					$this->msg( 'ticketrequest-category-label' )->escaped()
				) . $category
			) .
			Html::rawElement(
				'div',
				[ 'class' => 'ticketrequest-field' ],
				Html::rawElement( 'label', [
					'for' => 'ticketrequest-subject',
					'class' => 'ticketrequest-label',
				],
					$this->msg( 'ticketrequest-subject-label' )->escaped()
				) . $subject
			) .
			Html::rawElement(
				'div',
				[ 'class' => 'ticketrequest-field' ],
				Html::rawElement( 'label', [
					'for' => 'ticketrequest-details',
					'class' => 'ticketrequest-label',
				],
					$this->msg( 'ticketrequest-detail-label' )->escaped()
				) . $details
			) .
			$submit
		);
	}
}
