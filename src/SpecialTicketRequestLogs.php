<?php
namespace MediaWiki\Extension\TicketRequest;
use MediaWiki\Exception\PermissionsError;
use MediaWiki\Html\Html;
use MediaWiki\Linker\Linker;
use MediaWiki\MediaWikiServices;
use SpecialPage;
use User;

class SpecialTicketRequestLogs extends SpecialPage {
	private const PAGE_SIZES = [ 20, 50, 100, 250, 500 ];

	public function __construct() {
		parent::__construct( 'TicketLogs' );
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
		return $user->isAllowed( 'ticketrequest-view-log' ) ||
			$user->isAllowed( 'ticketrequest-manage' );
	}

	protected function displayRestrictionError() {
		throw new PermissionsError( null, [ 'ticketrequest-permission-denied' ] );
	}

	/** @inheritDoc */
	public function execute( $subPage ): void {
		parent::execute( $subPage );
		$this->getOutput()->addModuleStyles( 'ext.ticketrequest.styles' );
		$this->getOutput()->setPageTitle( $this->msg( 'ticketrequest-logs-title' )->text() );
		$this->getOutput()->addHTML(
			TicketRequestUi::navigation( 'TicketLogs', $this->getUser() )
		);
		$ticketId = trim( $this->getRequest()->getText( 'ticket_id', '' ) );
		$invalidTicketId = $ticketId !== '' && !TicketRequestUi::isValidTicketId( $ticketId );
		if ( $invalidTicketId ) {
			$this->getOutput()->addHTML(
				Html::errorBox( $this->msg( 'ticketrequest-error-status' )->escaped() )
			);
		}
		$userName = mb_substr(
			trim( $this->getRequest()->getText( 'username', '' ) ),
			0,
			255,
			'UTF-8'
		);
		$pageSize = $this->getRequest()->getInt( 'limit', 100 );
		if ( !in_array( $pageSize, self::PAGE_SIZES, true ) ) {
			$pageSize = 100;
		}
		$offset = max( 0, $this->getRequest()->getInt( 'offset', 0 ) );
		$input = Html::input(
			'ticket_id',
			$ticketId,
			'text',
			[
				'id' => 'ticketrequest-log-ticket-id',
				'class' => 'ticketrequest-input',
				'inputmode' => 'numeric',
				'pattern' => '[0-9]{12}',
				'maxlength' => 12,
				'placeholder' => $this->msg( 'ticketrequest-ticket-id-example' )->text(),
			]
		);
		$userNameInput = Html::input(
			'username',
			$userName,
			'text',
			[
				'id' => 'ticketrequest-log-username',
				'class' => 'ticketrequest-input',
				'maxlength' => 255,
			]
		);
		$form = Html::rawElement(
			'form',
			[
				'method' => 'get',
				'action' => $this->getPageTitle()->getLocalURL(),
				'class' => 'ticketrequest-form ticketrequest-filter-form',
			],
			Html::rawElement(
				'div',
				[ 'class' => 'ticketrequest-field' ],
				Html::rawElement(
					'label',
					[
						'for' => 'ticketrequest-log-ticket-id',
						'class' => 'ticketrequest-label',
					],
					$this->msg( 'ticketrequest-log-ticket-id-label' )->escaped()
				) . $input
			) .
			Html::rawElement(
				'div',
				[ 'class' => 'ticketrequest-field' ],
				Html::rawElement(
					'label',
					[
						'for' => 'ticketrequest-log-username',
						'class' => 'ticketrequest-label',
					],
					$this->msg( 'ticketrequest-log-username-label' )->escaped()
				) . $userNameInput
			) .
			Html::hidden( 'limit', $pageSize ) .
			Html::element(
				'button',
				[ 'type' => 'submit', 'class' => 'mw-ui-button mw-ui-progressive' ],
				$this->msg( 'ticketrequest-search-submit' )->text()
			)
		);
		$this->getOutput()->addHTML( $form );
		if ( !$invalidTicketId ) {
			$this->renderLog( $ticketId, $userName, $pageSize, $offset );
		}
	}

	private function renderLog(
		string $ticketId,
		string $userName,
		int $pageSize,
		int $offset
	): void {
		$db = MediaWikiServices::getInstance()->getDBLoadBalancerFactory()
			->getReplicaDatabase();
		$conditions = $ticketId !== '' ? [ 'tr_public_id' => $ticketId ] : [];
		$matchingUserIds = [];
		if ( $userName !== '' ) {
			$userNameCondition = 'user_name' . $db->buildLike(
				$db->anyString(),
				$userName,
				$db->anyString()
			);
			$userRows = $db->select(
				'user',
				[ 'user_id' ],
				[ $userNameCondition ],
				__METHOD__
			);
			foreach ( $userRows as $userRow ) {
				$matchingUserIds[] = (int)$userRow->user_id;
			}
			if ( !$matchingUserIds ) {
				$this->getOutput()->addWikiMsg( 'ticketrequest-log-empty' );
				return;
			}
			$conditions['trl_user'] = $matchingUserIds;
		}
		$conditions += TicketRequestPermissions::getTicketScope( $this->getUser() );
		$total = (int)$db->selectField(
			[ 'ticketrequest_log', 'ticketrequest' ],
			'COUNT(*)',
			$conditions,
			__METHOD__,
			[],
			[ 'ticketrequest' => [ 'JOIN', 'tr_id = trl_ticket' ] ]
		);
		$lastOffset = $total > 0 ? intdiv( $total - 1, $pageSize ) * $pageSize : 0;
		$offset = min( intdiv( $offset, $pageSize ) * $pageSize, $lastOffset );
		$rows = $total > 0
			? $db->select(
				[ 'ticketrequest_log', 'ticketrequest' ],
				[
					'trl_ticket',
					'tr_public_id',
					'trl_user',
					'trl_action',
					'trl_old_status',
					'trl_new_status',
					'trl_comment',
					'trl_created',
				],
				$conditions,
				__METHOD__,
				[
					'ORDER BY' => 'trl_id DESC',
					'LIMIT' => $pageSize,
					'OFFSET' => $offset,
				],
				[ 'ticketrequest' => [ 'JOIN', 'tr_id = trl_ticket' ] ]
			)
			: [];
		$userIds = [];
		foreach ( $rows as $row ) {
			$userIds[] = (int)$row->trl_user;
		}
		$users = [];
		if ( $userIds ) {
			$userRows = $db->select(
				'user',
				[ 'user_id', 'user_name' ],
				[ 'user_id' => array_unique( $userIds ) ],
				__METHOD__
			);
			foreach ( $userRows as $userRow ) {
				$users[(int)$userRow->user_id] = $userRow->user_name;
			}
		}
		$entries = '';
		foreach ( $rows as $row ) {
			$actorUserName = $users[(int)$row->trl_user] ?? null;
			$actor = $actorUserName === null
				? Html::element( 'span', [], $this->msg( 'ticketrequest-user-deleted' )->text() )
				: Linker::userLink( (int)$row->trl_user, $actorUserName );
			$details = '';
			if ( $row->trl_action === 'status-updated' ) {
				$event = $this->msg(
					'ticketrequest-log-status-updated',
					$this->msg( 'ticketrequest-status-' . $row->trl_old_status )->text(),
					$this->msg( 'ticketrequest-status-' . $row->trl_new_status )->text()
				)->text();
				$action = $this->msg( 'ticketrequest-log-line-status-updated' )->text();
				$details = Html::element( 'span', [], ': ' . $event );
				if ( $row->trl_comment ) {
					$details .= ' ' . TicketRequestUi::logReason( $row->trl_comment );
				}
			} elseif ( $row->trl_action === 'ticket-created' ) {
				$action = $this->msg( 'ticketrequest-log-line-ticket-created' )->text();
			} elseif ( $row->trl_action === 'comment-added' ) {
				$action = $this->msg( 'ticketrequest-log-line-comment-added' )->text();
			} elseif ( $row->trl_action === 'requester-comment-added' ) {
				$action = $this->msg( 'ticketrequest-log-line-requester-comment-added' )->text();
			} else {
				$action = $this->msg( 'ticketrequest-log-line-unknown' )->text();
				$details = Html::element(
					'span',
					[],
					': ' . $this->msg( 'ticketrequest-log-unknown' )->text()
				);
			}
			$ticketCell = TicketRequestPermissions::canViewTicketDetails( $this->getUser() )
				? Html::element(
					'a',
					[
						'href' => TicketRequestUi::ticketDetailUrl(
							(string)$row->tr_public_id
						),
						'class' => 'ticketrequest-log-ticket',
					],
					(string)$row->tr_public_id
				)
				: Html::element(
					'span',
					[ 'class' => 'ticketrequest-log-ticket' ],
					'#' . $row->tr_public_id
				);
			$timestamp = $this->getLanguage()->userTimeAndDate(
				$row->trl_created,
				$this->getUser()
			);
			$entries .= Html::rawElement(
				'li',
				[ 'class' => 'ticketrequest-log-entry' ],
				Html::element( 'time', [
					'datetime' => wfTimestamp( TS_ISO_8601, $row->trl_created ),
				], $timestamp ) . ', ' .
				$actor . ' ' . $action . ' ' . $ticketCell . $details
			);
		}
		if ( $entries === '' ) {
			$this->getOutput()->addWikiMsg( 'ticketrequest-log-empty' );
			return;
		}
		$this->getOutput()->addHTML(
			$this->buildPager( $ticketId, $userName, $pageSize, $offset, $lastOffset ) .
			Html::rawElement(
				'ul',
				[ 'class' => 'mw-logline ticketrequest-log-list' ],
				$entries
			) .
			$this->buildPager( $ticketId, $userName, $pageSize, $offset, $lastOffset )
		);
	}

	private function buildPager(
		string $ticketId,
		string $userName,
		int $pageSize,
		int $offset,
		int $lastOffset
	): string {
		$baseParams = [
			'limit' => $pageSize,
		];
		if ( $ticketId !== '' ) {
			$baseParams['ticket_id'] = $ticketId;
		}
		if ( $userName !== '' ) {
			$baseParams['username'] = $userName;
		}
		$newerOffset = max( 0, $offset - $pageSize );
		$olderOffset = min( $lastOffset, $offset + $pageSize );
		$positionLinks = '(' .
			$this->pagerLink( 'ticketrequest-log-newest', 0, $offset === 0, $baseParams ) .
			' | ' .
			$this->pagerLink( 'ticketrequest-log-oldest', $lastOffset, $offset === $lastOffset, $baseParams ) .
			')';
		$navigationLinks = '(' .
			$this->pagerLink(
				'ticketrequest-log-newer',
				$newerOffset,
				$offset === 0,
				$baseParams,
				$pageSize
			) .
			' | ' .
			$this->pagerLink(
				'ticketrequest-log-older',
				$olderOffset,
				$offset === $lastOffset,
				$baseParams,
				$pageSize
			) . ')';
		$pageSizeLinks = '';
		foreach ( self::PAGE_SIZES as $size ) {
			$sizeParams = $baseParams;
			$sizeParams['limit'] = $size;
			$sizeParams['offset'] = 0;
			if ( $pageSizeLinks !== '' ) {
				$pageSizeLinks .= ' | ';
			}
			$pageSizeLinks .= $size === $pageSize
				? Html::element( 'strong', [ 'aria-current' => 'true' ], (string)$size )
				: Html::element(
					'a',
					[ 'href' => $this->getPageTitle()->getLocalURL( $sizeParams ) ],
					(string)$size
				);
		}
		return Html::rawElement(
			'nav',
			[
				'class' => 'ticketrequest-log-pager',
				'aria-label' => $this->msg( 'ticketrequest-log-pagination' )->text(),
			],
			$positionLinks . ' ' .
			$this->msg( 'ticketrequest-log-view' )->text() . ' ' .
			$navigationLinks . ' (' . $pageSizeLinks . ')'
		);
	}

	private function pagerLink(
		string $messageKey,
		int $offset,
		bool $disabled,
		array $params,
		?int $count = null
	): string {
		$label = $count === null
			? $this->msg( $messageKey )->text()
			: $this->msg( $messageKey, $count )->text();
		if ( $disabled ) {
			return Html::element( 'span', [ 'class' => 'is-disabled' ], $label );
		}
		$params['offset'] = $offset;
		return Html::element(
			'a',
			[ 'href' => $this->getPageTitle()->getLocalURL( $params ) ],
			$label
		);
	}
}
