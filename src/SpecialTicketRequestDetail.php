<?php
namespace MediaWiki\Extension\TicketRequest;
use MediaWiki\Exception\PermissionsError;
use MediaWiki\Html\Html;
use MediaWiki\Linker\Linker;
use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\ParserOptions;
use SpecialPage;
use User;

class SpecialTicketRequestDetail extends SpecialPage {
	private bool $actionsSaved = false;

	public function __construct() {
		parent::__construct( 'TicketDetail' );
	}

	/** @inheritDoc */
	public function getRestriction(): string {
		return '';
	}

	/** @inheritDoc */
	public function isRestricted(): bool {
		return true;
	}

	/** @inheritDoc */
	public function userCanExecute( User $user ): bool {
		return TicketRequestPermissions::canViewTicketDetails( $user );
	}

	protected function displayRestrictionError() {
		throw new PermissionsError( null, [ 'ticketrequest-permission-denied' ] );
	}

	/** @inheritDoc */
	public function execute( $subPage ): void {
		parent::execute( $subPage );
		$this->getOutput()->addModuleStyles( 'ext.ticketrequest.styles' );
		$this->getOutput()->addModules( 'ext.ticketrequest.confirm' );
		$this->getOutput()->setPageTitle( $this->msg( 'ticketrequest-detail-title' )->text() );
		$ticketPublicId = $subPage !== null && $subPage !== ''
			? (string)$subPage
			: $this->getRequest()->getText( 'ticket_id', '' );
		if ( !TicketRequestUi::isValidTicketId( $ticketPublicId ) ) {
			$this->getOutput()->addHTML(
				Html::errorBox( $this->msg( 'ticketrequest-error-status' )->escaped() )
			);
			return;
		}
		$db = MediaWikiServices::getInstance()->getDBLoadBalancerFactory()
			->getPrimaryDatabase();
		$ticket = $db->selectRow(
			'ticketrequest',
			[ 'tr_id' ],
			[ 'tr_public_id' => $ticketPublicId ],
			__METHOD__
		);
		if ( !$ticket ) {
			$this->getOutput()->addHTML(
				Html::errorBox( $this->msg( 'ticketrequest-check-not-found' )->escaped() )
			);
			return;
		}
		$ticketId = (int)$ticket->tr_id;
		if ( $this->getRequest()->wasPosted() ) {
			$this->handleTicketAction( $ticketId );
		}
		$this->renderTicket( $ticketId );
	}

	private function handleTicketAction( int $ticketId ): void {
		$request = $this->getRequest();
		$user = $this->getUser();
		if ( !$user->isAllowed( 'ticketrequest-manage' ) ) {
			$this->getOutput()->addHTML(
				Html::errorBox( $this->msg( 'ticketrequest-error-permission' )->escaped() )
			);
			return;
		}
		if ( !$user->matchEditToken( $request->getVal( 'token', '' ) ) ) {
			$this->getOutput()->addHTML(
				Html::errorBox( $this->msg( 'ticketrequest-error-token' )->escaped() )
			);
			return;
		}
		if ( $ticketId < 1 ) {
			$this->getOutput()->addHTML(
				Html::errorBox( $this->msg( 'ticketrequest-error-status' )->escaped() )
			);
			return;
		}
		$status = $request->getVal( 'status', '' );
		$comment = trim( $request->getText( 'comment', '' ) );
		$reason = trim( $request->getText( 'reason', '' ) );
		if (
			( $status !== '' && !in_array( $status, TicketRequestPermissions::STATUSES, true ) ) ||
			mb_strlen( $comment, 'UTF-8' ) > 5000 ||
			mb_strlen( $reason, 'UTF-8' ) > 5000
		) {
			$this->getOutput()->addHTML(
				Html::errorBox( $this->msg( 'ticketrequest-action-error' )->escaped() )
			);
			return;
		}
		$db = MediaWikiServices::getInstance()->getDBLoadBalancerFactory()
			->getPrimaryDatabase();
		$ticket = $db->selectRow(
			'ticketrequest',
			[ 'tr_status', 'tr_user', 'tr_public_id' ],
			[ 'tr_id' => $ticketId ],
			__METHOD__
		);
		if ( !$ticket ) {
			$this->getOutput()->addHTML(
				Html::errorBox( $this->msg( 'ticketrequest-check-not-found' )->escaped() )
			);
			return;
		}
		$statusChanged = $status !== '' && $status !== $ticket->tr_status;
		if ( $comment === '' && !$statusChanged ) {
			$this->getOutput()->addHTML(
				Html::errorBox( $this->msg( 'ticketrequest-action-required' )->escaped() )
			);
			return;
		}
		if ( $statusChanged && $reason === '' ) {
			$this->getOutput()->addHTML(
				Html::errorBox( $this->msg( 'ticketrequest-status-reason-required' )->escaped() )
			);
			return;
		}
		$now = wfTimestampNow();
		$db->startAtomic( __METHOD__, $db::ATOMIC_CANCELABLE );
		try {
			$changes = [
				'tr_updated' => $now,
				'tr_handled_by' => $user->getId(),
			];
			if ( $statusChanged ) {
				$changes['tr_status'] = $status;
			}
			$db->update( 'ticketrequest', $changes, [ 'tr_id' => $ticketId ], __METHOD__ );
			if ( $comment !== '' ) {
				$db->insert(
					'ticketrequest_comment',
					[
						'trc_ticket' => $ticketId,
						'trc_user' => $user->getId(),
						'trc_comment' => $comment,
						'trc_created' => $now,
					],
					__METHOD__
				);
				$this->insertLogEntry(
					$db,
					$ticketId,
					$user->getId(),
					'comment-added',
					null,
					null,
					$comment,
					$now
				);
			}
			if ( $statusChanged ) {
				$this->insertLogEntry(
					$db,
					$ticketId,
					$user->getId(),
					'status-updated',
					(string)$ticket->tr_status,
					$status,
					$reason,
					$now
				);
			}
			$db->endAtomic( __METHOD__ );
		} catch ( \Throwable $exception ) {
			$db->cancelAtomic( __METHOD__ );
			throw $exception;
		}
		$notificationsSent = true;
		if ( $statusChanged ) {
			$notificationsSent = TicketRequestNotifications::notifyOwnerOfStatusChange(
				(int)$ticket->tr_user,
				(string)$ticket->tr_public_id,
				(string)$ticket->tr_status,
				$status,
				$user
			) && $notificationsSent;
		}
		if ( $comment !== '' ) {
			$notificationsSent = TicketRequestNotifications::notifyOwnerOfComment(
				(int)$ticket->tr_user,
				(string)$ticket->tr_public_id,
				$user
			) && $notificationsSent;
		}
		if ( !$notificationsSent ) {
			$this->getOutput()->addHTML(
				Html::warningBox( $this->msg( 'ticketrequest-notifications-unavailable' )->escaped() )
			);
		}
		$this->getOutput()->addWikiMsg(
			'ticketrequest-actions-updated',
			(string)$ticket->tr_public_id
		);
		$this->actionsSaved = true;
	}

	private function insertLogEntry(
		$db,
		int $ticketId,
		int $userId,
		string $action,
		?string $oldStatus,
		?string $newStatus,
		?string $note,
		string $timestamp
	): void {
		$db->insert(
			'ticketrequest_log',
			[
				'trl_ticket' => $ticketId,
				'trl_user' => $userId,
				'trl_action' => $action,
				'trl_old_status' => $oldStatus,
				'trl_new_status' => $newStatus,
				'trl_comment' => $note,
				'trl_created' => $timestamp,
			],
			__METHOD__
		);
	}

	private function renderTicket( int $ticketId ): void {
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
				'tr_details',
				'tr_status',
				'tr_created',
				'tr_updated',
				'tr_handled_by',
			],
			[ 'tr_id' => $ticketId ],
			__METHOD__
		);
		if ( !$ticket ) {
			$this->getOutput()->addHTML(
				Html::errorBox( $this->msg( 'ticketrequest-check-not-found' )->escaped() )
			);
			return;
		}
		if (
			(int)$ticket->tr_user !== $this->getUser()->getId() &&
			!TicketRequestPermissions::canViewAllTickets( $this->getUser() )
		) {
			$this->getOutput()->addHTML(
				Html::errorBox( $this->msg( 'ticketrequest-check-not-found' )->escaped() )
			);
			return;
		}
		$this->getOutput()->addHTML(
			TicketRequestUi::navigation(
				'TicketDetail',
				$this->getUser(),
				(string)$ticket->tr_public_id
			)
		);
		$requester = User::newFromId( (int)$ticket->tr_user );
		$requesterName = $requester->isRegistered()
			? $requester->getName()
			: $this->msg( 'ticketrequest-user-deleted' )->text();
		$requesterLink = $requester->isRegistered()
			? Linker::userLink( $requester->getId(), $requesterName )
			: Html::element( 'span', [], $requesterName );
		$handler = $ticket->tr_handled_by === null
			? null
			: User::newFromId( (int)$ticket->tr_handled_by );
		$handlerName = $handler === null
			? $this->msg( 'ticketrequest-not-handled' )->text()
			: ( $handler->isRegistered()
				? $handler->getName()
				: $this->msg( 'ticketrequest-user-deleted' )->text() );
		$handlerLink = $handler !== null && $handler->isRegistered()
			? Linker::userLink( $handler->getId(), $handlerName )
			: Html::element( 'span', [], $handlerName );
		$status = (string)$ticket->tr_status;
		$statusLabel = $this->msg( 'ticketrequest-status-' . $status )->text();
		$info = [
			'id' => (string)$ticket->tr_public_id,
			'category' => $this->msg( 'ticketrequest-category-' . $ticket->tr_category )->text(),
			'requester' => $requesterName,
			'status' => $statusLabel,
			'created' => $this->getLanguage()->userTimeAndDate( $ticket->tr_created, $this->getUser() ),
			'updated' => $this->getLanguage()->userTimeAndDate( $ticket->tr_updated, $this->getUser() ),
			'handled-by' => $handlerName,
		];
		$information = $this->renderInformation( $info, [
			'category' => TicketRequestUi::categoryBadge(
				(string)$ticket->tr_category,
				$info['category']
			),
			'requester' => $requesterLink,
			'status' => TicketRequestUi::statusBadge( $status, $statusLabel ),
			'handled-by' => $handlerLink,
		] );
		$report = Html::element( 'h2', [ 'class' => 'ticketrequest-subject-heading' ], $ticket->tr_subject );
		$detailsOutput = MediaWikiServices::getInstance()->getParser()->parse(
			(string)$ticket->tr_details,
			$this->getPageTitle(),
			ParserOptions::newFromUser( $this->getUser() )
		);
		$this->getOutput()->addModules( $detailsOutput->getModules() );
		$this->getOutput()->addModuleStyles( $detailsOutput->getModuleStyles() );
		$detailsHtml = method_exists( $detailsOutput, 'getContentHolderText' )
			? $detailsOutput->getContentHolderText()
			: $detailsOutput->getText();
		$report .= Html::rawElement(
			'section',
			[ 'class' => 'ticketrequest-report-section' ],
			Html::rawElement(
				'div',
				[ 'class' => 'ticketrequest-prose ticketrequest-details-content' ],
				$detailsHtml
			)
		);
		$report .= $information;
		$this->getOutput()->addHTML(
			Html::rawElement(
				'section',
				[ 'class' => 'ticketrequest-panel ticketrequest-ticket-panel' ],
				$report
			)
		);
		$this->getOutput()->addHTML(
			$this->renderActivityPanel( $ticketId )
		);
		if ( $this->getUser()->isAllowed( 'ticketrequest-manage' ) ) {
			$this->getOutput()->addHTML(
				$this->buildActionForm( $ticketId, (string)$ticket->tr_public_id )
			);
		}
	}

	private function renderInformation( array $info, array $htmlValues = [] ): string {
		$rows = '';
		foreach ( $info as $field => $value ) {
			$content = isset( $htmlValues[$field] )
				? Html::rawElement( 'td', [], $htmlValues[$field] )
				: Html::element( 'td', [], $value );
			$rows .= Html::rawElement(
				'tr',
				[],
				Html::element(
					'th',
					[ 'scope' => 'row' ],
					$this->msg( 'ticketrequest-check-field-' . $field )->text()
				) .
				$content
			);
		}
		return Html::rawElement(
			'section',
			[ 'class' => 'ticketrequest-report-section ticketrequest-information' ],
			Html::element( 'h3', [], $this->msg( 'ticketrequest-info-title' )->text() ) .
			Html::rawElement(
				'table',
				[ 'class' => 'ticketrequest-info-table' ],
				Html::rawElement( 'tbody', [], $rows )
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
			$actor = $comment->user_name ?? $this->msg( 'ticketrequest-user-deleted' )->text();
			$meta = $this->msg(
				'ticketrequest-comment-meta',
				$actor,
				$this->getLanguage()->userTimeAndDate( $comment->trc_created, $this->getUser() )
			)->text();
			$list .= Html::rawElement(
				'li',
				[ 'class' => 'ticketrequest-comment' ],
				Html::element( 'p', [ 'class' => 'ticketrequest-comment-meta' ], $meta ) .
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
		$columns = $this->renderComments( $ticketId ) .
			$this->renderStatusReasonHistory( $ticketId );
		return Html::rawElement(
			'section',
			[ 'class' => 'ticketrequest-panel ticketrequest-activity-panel' ],
			Html::rawElement(
				'div',
				[ 'class' => 'ticketrequest-activity-grid' ],
				$columns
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
			$actor = $row->user_name ?? $this->msg( 'ticketrequest-user-deleted' )->text();
			$description = $this->msg(
				'ticketrequest-log-status-updated',
				$this->msg( 'ticketrequest-status-' . $row->trl_old_status )->text(),
				$this->msg( 'ticketrequest-status-' . $row->trl_new_status )->text()
			)->text();
			$descriptionHtml = Html::element( 'span', [], $description );
			if ( $row->trl_comment ) {
				$descriptionHtml .= ' ' . TicketRequestUi::logReason( $row->trl_comment );
			}
			$meta = $this->msg(
				'ticketrequest-comment-meta',
				$actor,
				$this->getLanguage()->userTimeAndDate( $row->trl_created, $this->getUser() )
			)->text();
			$list .= Html::rawElement(
				'li',
				[ 'class' => 'ticketrequest-comment' ],
				Html::element( 'p', [ 'class' => 'ticketrequest-comment-meta' ], $meta ) .
				Html::rawElement( 'p', [], $descriptionHtml )
			);
		}
		if ( $list !== '' ) {
			return Html::rawElement(
				'section',
				[ 'class' => 'ticketrequest-activity-column ticketrequest-log-panel' ],
				Html::element( 'h3', [], $this->msg( 'ticketrequest-status-history-title' )->text() ) .
				Html::rawElement( 'ol', [ 'class' => 'ticketrequest-comments' ], $list )
			);
		}
		return '';
	}

	private function buildActionForm( int $ticketId, string $ticketPublicId ): string {
		$request = $this->getRequest();
		$selectedStatus = $this->actionsSaved ? '' : $request->getVal( 'status', '' );
		$commentValue = $this->actionsSaved ? '' : $request->getText( 'comment', '' );
		$reasonValue = $this->actionsSaved ? '' : $request->getText( 'reason', '' );
		$options = Html::element(
			'option',
			[
				'value' => '',
				'selected' => $selectedStatus === '' ||
					!in_array( $selectedStatus, TicketRequestPermissions::STATUSES, true ),
			],
			$this->msg( 'ticketrequest-no-status-change' )->text()
		);
		foreach ( TicketRequestPermissions::STATUSES as $status ) {
			$options .= Html::element(
				'option',
				[
					'value' => $status,
					'selected' => $selectedStatus === $status,
				],
				$this->msg( 'ticketrequest-status-' . $status )->text()
			);
		}
		$statusSelect = Html::rawElement(
			'select',
			[
				'name' => 'status',
				'id' => 'ticketrequest-status',
				'class' => 'ticketrequest-input',
			],
			$options
		);
		$comment = Html::element(
			'textarea',
			[
				'name' => 'comment',
				'id' => 'ticketrequest-comment',
				'class' => 'ticketrequest-input',
				'rows' => 6,
				'maxlength' => 5000,
			],
			$commentValue
		);
		$reason = Html::element(
			'textarea',
			[
				'name' => 'reason',
				'id' => 'ticketrequest-status-reason',
				'class' => 'ticketrequest-input',
				'rows' => 2,
				'maxlength' => 5000,
			],
			$reasonValue
		);
		$fields =
			$this->renderActionField(
				'ticketrequest-status',
				'ticketrequest-action-status-label',
				$statusSelect
			) .
			$this->renderActionField(
				'ticketrequest-status-reason',
				'ticketrequest-status-reason-label',
				$reason
			) .
			$this->renderActionField(
				'ticketrequest-comment',
				'ticketrequest-comment-label',
				$comment
			);
		$form = Html::hidden( 'token', $this->getUser()->getEditToken() ) .
			$fields .
			Html::element(
				'button',
				[
					'type' => 'submit',
					'class' => 'mw-ui-button mw-ui-progressive ticketrequest-action-submit',
				],
				$this->msg( 'ticketrequest-confirm-actions' )->text()
			);
		return Html::rawElement(
			'section',
			[ 'id' => 'ticketrequest-actions', 'class' => 'ticketrequest-actions-panel' ],
			Html::rawElement(
				'form',
				[
					'method' => 'post',
					'action' => SpecialPage::getTitleFor(
						'TicketDetail',
						$ticketPublicId
					)->getLocalURL(),
					'class' => 'ticketrequest-action-form ticketrequest-confirm-form',
					'data-confirm-title' => $this->msg( 'ticketrequest-confirm-action-title' )->text(),
				],
				$form
			)
		);
	}

	private function renderActionField( string $id, string $labelKey, string $input ): string {
		return Html::rawElement(
			'div',
			[ 'class' => 'ticketrequest-field' ],
			Html::rawElement(
				'label',
				[ 'for' => $id, 'class' => 'ticketrequest-label' ],
				$this->msg( $labelKey )->escaped()
			) . $input
		);
	}
}
