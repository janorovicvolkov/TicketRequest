<?php
namespace MediaWiki\Extension\TicketRequest;
use MediaWiki\Html\Html;
use MediaWiki\Linker\Linker;
use MediaWiki\MediaWikiServices;
use SpecialPage;
use User;

class SpecialTicketRequestCheck extends SpecialPage {
	public function __construct() {
		parent::__construct( 'TicketCheck' );
	}

	/** @inheritDoc */
	public function getRestriction(): string {
		return '';
	}

	/** @inheritDoc */
	public function userCanExecute( User $user ): bool {
		return true;
	}

	/** @inheritDoc */
	public function execute( $subPage ): void {
		parent::execute( $subPage );
		$this->getOutput()->addModuleStyles( 'ext.ticketrequest.styles' );
		$this->getOutput()->addModules( 'ext.ticketrequest.confirm' );
		$this->getOutput()->setPageTitle( $this->msg( 'ticketrequest-check-title' )->text() );
		$ticketPublicId = trim( $this->getRequest()->getText( 'ticket_id', '' ) );
		if ( $ticketPublicId !== '' ) {
			$this->renderTicket( $ticketPublicId );
		}
		$this->getOutput()->addHTML( $this->buildLookupForm( $ticketPublicId ) );
	}

	private function renderTicket( string $ticketPublicId ): void {
		if ( !TicketRequestUi::isValidTicketId( $ticketPublicId ) ) {
			$this->getOutput()->addHTML(
				Html::errorBox( $this->msg( 'ticketrequest-check-not-found' )->escaped() )
			);
			return;
		}
		$db = MediaWikiServices::getInstance()->getDBLoadBalancerFactory()
			->getPrimaryDatabase();
		$ticket = $db->selectRow(
			'ticketrequest',
			[
				'tr_id',
				'tr_public_id',
				'tr_user',
				'tr_category',
				'tr_subject',
				'tr_status',
				'tr_created',
				'tr_updated',
			],
			[ 'tr_public_id' => $ticketPublicId ],
			__METHOD__
		);
		if ( !$ticket || (int)$ticket->tr_user !== $this->getUser()->getId() ) {
			$this->getOutput()->addHTML(
				Html::errorBox( $this->msg( 'ticketrequest-check-not-found' )->escaped() )
			);
			return;
		}
		$ticketId = (int)$ticket->tr_id;
		$commentValue = '';
		if ( $this->getRequest()->wasPosted() ) {
			$commentValue = trim( $this->getRequest()->getText( 'owner_comment', '' ) );
			if ( !$this->getUser()->matchEditToken( $this->getRequest()->getVal( 'token', '' ) ) ) {
				$this->getOutput()->addHTML(
					Html::errorBox( $this->msg( 'ticketrequest-error-token' )->escaped() )
				);
			} elseif ( $commentValue === '' || mb_strlen( $commentValue, 'UTF-8' ) > 5000 ) {
				$this->getOutput()->addHTML(
					Html::errorBox( $this->msg( 'ticketrequest-comment-error' )->escaped() )
				);
			} else {
				$this->saveOwnerComment( $ticketId, $commentValue );
				$this->getOutput()->addWikiMsg(
					'ticketrequest-owner-comment-added',
					$ticketPublicId
				);
				$commentValue = '';
			}
		}
		$status = (string)$ticket->tr_status;
		$statusLabel = $this->msg( 'ticketrequest-status-' . $status )->text();
		$rows = [
			'id' => (string)$ticket->tr_public_id,
			'category' => $this->msg( 'ticketrequest-category-' . $ticket->tr_category )->text(),
			'status' => $statusLabel,
			'created' => $this->getLanguage()->userTimeAndDate(
				$ticket->tr_created,
				$this->getUser()
			),
			'updated' => $this->getLanguage()->userTimeAndDate(
				$ticket->tr_updated,
				$this->getUser()
			),
		];
		$htmlRows = '';
		foreach ( $rows as $field => $value ) {
			if ( $field === 'status' ) {
				$content = Html::rawElement(
					'td',
					[],
					TicketRequestUi::statusBadge( $status, $statusLabel )
				);
			} elseif ( $field === 'category' ) {
				$content = Html::rawElement(
					'td',
					[],
					TicketRequestUi::categoryBadge( (string)$ticket->tr_category, $value )
				);
			} else {
				$content = Html::element( 'td', [], $value );
			}
			$htmlRows .= Html::rawElement(
				'tr',
				[],
				Html::element(
					'th',
					[ 'scope' => 'row' ],
					$this->msg( 'ticketrequest-check-field-' . $field )->text()
				) . $content
			);
		}
		$this->getOutput()->addHTML(
			Html::rawElement(
				'section',
				[ 'class' => 'ticketrequest-panel ticketrequest-ticket-panel' ],
				Html::rawElement(
					'section',
					[ 'class' => 'ticketrequest-report-section ticketrequest-information' ],
					Html::element( 'h3', [], $this->msg( 'ticketrequest-info-title' )->text() ) .
					Html::rawElement(
						'table',
						[ 'class' => 'ticketrequest-info-table ticketrequest-check-table' ],
						Html::rawElement( 'tbody', [], $htmlRows )
					)
				)
			)
		);
		$this->getOutput()->addHTML( $this->renderActivityPanel( $ticketId ) );
		$this->getOutput()->addHTML(
			$this->buildOwnerCommentForm( $ticketId, $ticketPublicId, $commentValue )
		);
	}

	private function saveOwnerComment( int $ticketId, string $comment ): void {
		$db = MediaWikiServices::getInstance()->getDBLoadBalancerFactory()
			->getPrimaryDatabase();
		$userId = $this->getUser()->getId();
		$timestamp = wfTimestampNow();
		$db->startAtomic( __METHOD__, $db::ATOMIC_CANCELABLE );
		try {
			$db->insert(
				'ticketrequest_comment',
				[
					'trc_ticket' => $ticketId,
					'trc_user' => $userId,
					'trc_comment' => $comment,
					'trc_created' => $timestamp,
				],
				__METHOD__
			);
			$db->insert(
				'ticketrequest_log',
				[
					'trl_ticket' => $ticketId,
					'trl_user' => $userId,
					'trl_action' => 'requester-comment-added',
					'trl_old_status' => null,
					'trl_new_status' => null,
					'trl_comment' => $comment,
					'trl_created' => $timestamp,
				],
				__METHOD__
			);
			$db->update(
				'ticketrequest',
				[ 'tr_updated' => $timestamp ],
				[ 'tr_id' => $ticketId ],
				__METHOD__
			);
			$db->endAtomic( __METHOD__ );
		} catch ( \Throwable $exception ) {
			$db->cancelAtomic( __METHOD__ );
			throw $exception;
		}
	}

	private function buildOwnerCommentForm(
		int $ticketId,
		string $ticketPublicId,
		string $commentValue
	): string {
		$comment = Html::element(
			'textarea',
			[
				'name' => 'owner_comment',
				'id' => 'ticketrequest-owner-comment',
				'class' => 'ticketrequest-input',
				'rows' => 6,
				'maxlength' => 5000,
				'required' => true,
			],
			$commentValue
		);
		$form = Html::hidden( 'token', $this->getUser()->getEditToken() ) .
			Html::rawElement(
				'div',
				[ 'class' => 'ticketrequest-field' ],
				Html::rawElement(
					'label',
					[
						'for' => 'ticketrequest-owner-comment',
						'class' => 'ticketrequest-label',
					],
					$this->msg( 'ticketrequest-owner-comment-title' )->escaped()
				) . $comment
			) .
			Html::element(
				'button',
				[ 'type' => 'submit', 'class' => 'mw-ui-button mw-ui-progressive' ],
				$this->msg( 'ticketrequest-owner-comment-submit' )->text()
			);
		return Html::rawElement(
			'section',
			[ 'class' => 'ticketrequest-panel ticketrequest-owner-comment-panel' ],
			Html::rawElement(
				'form',
				[
					'method' => 'post',
					'action' => $this->getPageTitle()->getLocalURL(
						[ 'ticket_id' => $ticketPublicId ]
					),
					'class' => 'ticketrequest-comment-form ticketrequest-confirm-form',
					'data-confirm-title' => $this->msg( 'ticketrequest-confirm-comment-title' )->text(),
				],
				$form
			)
		);
	}

	private function renderComments( int $ticketId ): string {
		$db = MediaWikiServices::getInstance()->getDBLoadBalancerFactory()
			->getPrimaryDatabase();
		$comments = $db->select(
			[ 'ticketrequest_comment', 'user' ],
			[ 'trc_user', 'trc_comment', 'trc_created', 'user_name' ],
			[ 'trc_ticket' => $ticketId ],
			__METHOD__,
			[ 'ORDER BY' => 'trc_id ASC' ],
			[ 'user' => [ 'LEFT JOIN', 'user_id = trc_user' ] ]
		);
		$list = '';
		foreach ( $comments as $comment ) {
			$userName = $comment->user_name ?? null;
			$actor = $userName === null
				? Html::element( 'span', [], $this->msg( 'ticketrequest-user-deleted' )->text() )
				: Linker::userLink( (int)$comment->trc_user, $userName );
			$list .= Html::rawElement(
				'li',
				[ 'class' => 'ticketrequest-comment' ],
				Html::rawElement(
					'p',
					[ 'class' => 'ticketrequest-comment-meta' ],
					$actor .
					Html::element( 'span', [], ' · ' . $this->getLanguage()->userTimeAndDate(
						$comment->trc_created,
						$this->getUser()
					) )
				) .
				Html::element( 'div', [ 'class' => 'ticketrequest-comment-text' ], $comment->trc_comment )
			);
		}
		$content = $list === ''
			? Html::element( 'p', [], $this->msg( 'ticketrequest-comments-empty' )->text() )
			: Html::rawElement( 'ol', [ 'class' => 'ticketrequest-comments' ], $list );
		return Html::rawElement(
			'section',
			[ 'class' => 'ticketrequest-activity-column ticketrequest-comments-panel' ],
			Html::element( 'h3', [], $this->msg( 'ticketrequest-comments-title' )->text() ) .
			$content
		);
	}

	private function renderActivityPanel( int $ticketId ): string {
		return Html::rawElement(
			'section',
			[ 'class' => 'ticketrequest-panel ticketrequest-activity-panel' ],
			Html::rawElement(
				'div',
				[ 'class' => 'ticketrequest-activity-grid' ],
				$this->renderComments( $ticketId ) .
				$this->renderStatusReasonHistory( $ticketId )
			)
		);
	}

	private function renderStatusReasonHistory( int $ticketId ): string {
		$db = MediaWikiServices::getInstance()->getDBLoadBalancerFactory()
			->getPrimaryDatabase();
		$rows = $db->select(
			[ 'ticketrequest_log', 'user' ],
			[
				'trl_user',
				'trl_old_status',
				'trl_new_status',
				'trl_comment',
				'trl_created',
				'user_name',
			],
			[
				'trl_ticket' => $ticketId,
				'trl_action' => 'status-updated',
			],
			__METHOD__,
			[ 'ORDER BY' => 'trl_id ASC' ],
			[ 'user' => [ 'LEFT JOIN', 'user_id = trl_user' ] ]
		);
		$list = '';
		foreach ( $rows as $row ) {
			$actor = $row->user_name === null
				? Html::element( 'span', [], $this->msg( 'ticketrequest-user-deleted' )->text() )
				: Linker::userLink( (int)$row->trl_user, $row->user_name );
			$description = $this->msg(
				'ticketrequest-log-status-updated',
				$this->msg( 'ticketrequest-status-' . $row->trl_old_status )->text(),
				$this->msg( 'ticketrequest-status-' . $row->trl_new_status )->text()
			)->text();
			$descriptionHtml = Html::element( 'span', [], $description );
			if ( $row->trl_comment ) {
				$descriptionHtml .= ' ' . TicketRequestUi::logReason( $row->trl_comment );
			}
			$meta = $actor . Html::element(
				'span',
				[],
				' · ' . $this->getLanguage()->userTimeAndDate(
					$row->trl_created,
					$this->getUser()
				)
			);
			$list .= Html::rawElement(
				'li',
				[ 'class' => 'ticketrequest-comment' ],
				Html::rawElement( 'p', [ 'class' => 'ticketrequest-comment-meta' ], $meta ) .
				Html::rawElement( 'p', [], $descriptionHtml )
			);
		}
		$content = $list === ''
			? Html::element( 'p', [], $this->msg( 'ticketrequest-log-empty' )->text() )
			: Html::rawElement( 'ol', [ 'class' => 'ticketrequest-comments' ], $list );
		return Html::rawElement(
			'section',
			[ 'class' => 'ticketrequest-activity-column ticketrequest-log-panel' ],
			Html::element( 'h3', [], $this->msg( 'ticketrequest-status-history-title' )->text() ) .
			$content
		);
	}

	private function buildLookupForm( string $ticketPublicId ): string {
		$input = Html::input(
			'ticket_id',
			$ticketPublicId,
			'text',
			[
				'id' => 'ticketrequest-check-id',
				'class' => 'ticketrequest-input',
				'inputmode' => 'numeric',
				'pattern' => '[0-9]{12}',
				'maxlength' => 12,
				'placeholder' => $this->msg( 'ticketrequest-ticket-id-example' )->text(),
				'required' => true,
			]
		);
		return Html::rawElement(
			'form',
			[
				'method' => 'get',
				'action' => $this->getPageTitle()->getLocalURL(),
				'class' => 'ticketrequest-form',
			],
			Html::rawElement(
				'div',
				[ 'class' => 'ticketrequest-field' ],
				Html::rawElement(
					'label',
					[
						'for' => 'ticketrequest-check-id',
						'class' => 'ticketrequest-label',
					],
					$this->msg( 'ticketrequest-check-id-label' )->escaped()
				) . $input
			) .
			Html::element(
				'button',
				[ 'type' => 'submit', 'class' => 'mw-ui-button mw-ui-progressive' ],
				$this->msg( 'ticketrequest-check-submit' )->text()
			)
		);
	}
}
