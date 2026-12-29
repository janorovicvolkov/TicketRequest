<?php
namespace MediaWiki\Extension\TicketRequest;
use MediaWiki\Exception\PermissionsError;
use MediaWiki\Html\Html;
use MediaWiki\Linker\Linker;
use MediaWiki\MediaWikiServices;
use SpecialPage;

class SpecialTicketRequestDashboard extends SpecialPage {
	public function __construct() {
		parent::__construct( 'TicketDashboard' );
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
	public function userCanExecute( \User $user ): bool {
		return TicketRequestPermissions::canViewTickets( $user );
	}

	protected function displayRestrictionError() {
		throw new PermissionsError( null, [ 'ticketrequest-permission-denied' ] );
	}

	/** @inheritDoc */
	public function execute( $subPage ): void {
		parent::execute( $subPage );
		$this->getOutput()->addModuleStyles( 'ext.ticketrequest.styles' );
		$this->getOutput()->setPageTitle( $this->msg( 'ticketrequest-dashboard-title' )->text() );
		$this->getOutput()->addHTML(
			TicketRequestUi::navigation( 'TicketDashboard', $this->getUser() )
		);
		$this->getOutput()->addHTML(
			TicketRequestUi::notice(
				$this->msg( 'ticketrequest-dashboard-notice-title' )->text(),
				[
					$this->msg( 'ticketrequest-dashboard-notice-confidentiality' )->text(),
					$this->msg( 'ticketrequest-dashboard-notice-audit' )->text(),
				]
			)
		);
		$this->renderTickets();
	}

	private function renderTickets(): void {
		$db = MediaWikiServices::getInstance()->getDBLoadBalancerFactory()
			->getReplicaDatabase();
		$scope = TicketRequestPermissions::getTicketScope( $this->getUser() );
		$statistics = $this->getTicketStatistics( $db, $scope );
		$this->getOutput()->addHTML( $this->renderStatistics( $statistics ) );
		$fields = [
			'tr_id',
			'tr_public_id',
			'tr_category',
			'tr_subject',
			'tr_status',
			'tr_created',
			'tr_handled_by',
		];
		$latestRows = $db->select(
			'ticketrequest',
			$fields,
			$scope,
			__METHOD__,
			[ 'ORDER BY' => 'tr_id DESC', 'LIMIT' => 25 ]
		);
		$handledConditions = $scope + [ 'tr_handled_by' => $this->getUser()->getId() ];
		$handledRows = $db->select(
			'ticketrequest',
			$fields,
			$handledConditions,
			__METHOD__,
			[ 'ORDER BY' => 'tr_id DESC', 'LIMIT' => 100 ]
		);
		$this->getOutput()->addHTML(
			$this->renderTicketTable(
				$db,
				$latestRows,
				'ticketrequest-dashboard-latest-title',
				'ticketrequest-no-tickets'
			) .
			$this->renderTicketTable(
				$db,
				$handledRows,
				'ticketrequest-dashboard-handled-title',
				'ticketrequest-dashboard-no-handled'
			)
		);
	}

	private function renderTicketTable(
		$db,
		$rows,
		string $titleKey,
		string $emptyMessageKey
	): string {
		$handlerIds = [];
		foreach ( $rows as $row ) {
			if ( $row->tr_handled_by !== null ) {
				$handlerIds[] = (int)$row->tr_handled_by;
			}
		}
		$handlers = [];
		if ( $handlerIds ) {
			$handlerRows = $db->select(
				'user',
				[ 'user_id', 'user_name' ],
				[ 'user_id' => array_unique( $handlerIds ) ],
				__METHOD__
			);
			foreach ( $handlerRows as $handlerRow ) {
				$handlers[(int)$handlerRow->user_id] = $handlerRow->user_name;
			}
		}
		$body = '';
		foreach ( $rows as $row ) {
			$body .= $this->renderTicket( $row, $handlers );
		}
		$content = $body === ''
			? Html::element( 'p', [], $this->msg( $emptyMessageKey )->text() )
			: $this->buildTicketTable( $body );

		return Html::rawElement(
			'section',
			[ 'class' => 'ticketrequest-dashboard-table-section' ],
			Html::element( 'h3', [], $this->msg( $titleKey )->text() ) .
			$content
		);
	}

	private function buildTicketTable( string $body ): string {
		$header = '';
		foreach ( [ 'id', 'category', 'subject', 'created', 'status', 'handled-by', 'view' ] as $column ) {
			$header .= Html::element(
				'th',
				[ 'scope' => 'col' ],
				$this->msg( 'ticketrequest-column-' . $column )->text()
			);
		}
		$table = Html::rawElement(
			'table',
			[ 'class' => 'ticketrequest-table ticketrequest-data-table' ],
			Html::rawElement( 'thead', [], Html::rawElement( 'tr', [], $header ) ) .
			Html::rawElement( 'tbody', [], $body )
		);
		return Html::rawElement(
			'div',
			[ 'class' => 'ticketrequest-table-frame ticketrequest-table-wrapper' ],
			$table
		);
	}

	private function getTicketStatistics( $db, array $scope ): array {
		$counts = [
			'total' => 0,
			'categories' => array_fill_keys( TicketRequestPermissions::CATEGORIES, 0 ),
			'statuses' => array_fill_keys( TicketRequestPermissions::STATUSES, 0 ),
			'categoryStatuses' => [],
		];
		foreach ( TicketRequestPermissions::CATEGORIES as $category ) {
			$counts['categoryStatuses'][$category] = array_fill_keys(
				TicketRequestPermissions::STATUSES,
				0
			);
		}
		$rows = $db->select(
			'ticketrequest',
			[
				'tr_category',
				'tr_status',
				'COUNT(*) AS ticket_count',
			],
			$scope,
			__METHOD__,
			[ 'GROUP BY' => [ 'tr_category', 'tr_status' ] ]
		);
		foreach ( $rows as $row ) {
			$count = (int)$row->ticket_count;
			$counts['total'] += $count;
			if ( isset( $counts['categories'][$row->tr_category] ) ) {
				$counts['categories'][$row->tr_category] += $count;
			}
			if ( isset( $counts['statuses'][$row->tr_status] ) ) {
				$counts['statuses'][$row->tr_status] += $count;
			}
			if ( isset( $counts['categoryStatuses'][$row->tr_category][$row->tr_status] ) ) {
				$counts['categoryStatuses'][$row->tr_category][$row->tr_status] += $count;
			}
		}
		return $counts;
	}

	private function renderStatistics( array $statistics ): string {
		$header = Html::element(
			'th',
			[ 'scope' => 'col' ],
			$this->msg( 'ticketrequest-column-category' )->text()
		);
		foreach ( TicketRequestPermissions::STATUSES as $status ) {
			$header .= Html::element(
				'th',
				[ 'scope' => 'col' ],
				$this->msg( 'ticketrequest-status-' . $status )->text()
			);
		}
		$header .= Html::element(
			'th',
			[ 'scope' => 'col' ],
			$this->msg( 'ticketrequest-statistics-total' )->text()
		);
		$body = '';
		foreach ( TicketRequestPermissions::CATEGORIES as $category ) {
			$cells = Html::element(
				'th',
				[ 'scope' => 'row' ],
				$this->msg( 'ticketrequest-category-' . $category )->text()
			);
			foreach ( TicketRequestPermissions::STATUSES as $status ) {
				$cells .= Html::element(
					'td',
					[],
					(string)$statistics['categoryStatuses'][$category][$status]
				);
			}
			$cells .= Html::element( 'td', [], (string)$statistics['categories'][$category] );
			$body .= Html::rawElement( 'tr', [], $cells );
		}
		$totalCells = Html::element(
			'th',
			[ 'scope' => 'row' ],
			$this->msg( 'ticketrequest-statistics-total' )->text()
		);
		foreach ( TicketRequestPermissions::STATUSES as $status ) {
			$totalCells .= Html::element( 'td', [], (string)$statistics['statuses'][$status] );
		}
		$totalCells .= Html::element( 'td', [], (string)$statistics['total'] );
		$body .= Html::rawElement( 'tr', [ 'class' => 'ticketrequest-statistics-total-row' ], $totalCells );
		$table = Html::rawElement(
			'table',
			[ 'class' => 'ticketrequest-data-table' ],
			Html::rawElement( 'thead', [], Html::rawElement( 'tr', [], $header ) ) .
			Html::rawElement( 'tbody', [], $body )
		);
		return Html::rawElement(
			'section',
			[ 'class' => 'ticketrequest-statistics' ],
			Html::element( 'h3', [], $this->msg( 'ticketrequest-statistics-title' )->text() ) .
			Html::rawElement(
				'div',
				[ 'class' => 'ticketrequest-table-frame ticketrequest-table-wrapper' ],
				$table
			)
		);
	}

	private function renderTicket( $row, array $handlers ): string {
		$category = $this->msg( 'ticketrequest-category-' . $row->tr_category )->text();
		$created = $this->getLanguage()->userTimeAndDate( $row->tr_created, $this->getUser() );
		$handlerName = $row->tr_handled_by === null
			? $this->msg( 'ticketrequest-not-handled' )->text()
			: ( $handlers[(int)$row->tr_handled_by] ?? $this->msg( 'ticketrequest-user-deleted' )->text() );
		$handlerLink = $row->tr_handled_by !== null && isset( $handlers[(int)$row->tr_handled_by] )
			? Linker::userLink( (int)$row->tr_handled_by, $handlerName )
			: Html::element( 'span', [], $handlerName );
		$canViewDetails = TicketRequestPermissions::canViewTicketDetails( $this->getUser() );
		$subject = $canViewDetails
			? Html::element( 'td', [], $row->tr_subject )
			: Html::element( 'td', [], $this->msg( 'ticketrequest-subject-hidden' )->text() );
		$cells = [
			Html::element( 'td', [], (string)$row->tr_public_id ),
			Html::rawElement( 'td', [], TicketRequestUi::categoryBadge(
				(string)$row->tr_category,
				$category
			) ),
			$subject,
			Html::element( 'td', [], $created ),
			Html::rawElement( 'td', [], TicketRequestUi::statusBadge(
				$row->tr_status,
				$this->msg( 'ticketrequest-status-' . $row->tr_status )->text()
			) ),
			Html::rawElement( 'td', [], $handlerLink ),
			Html::rawElement(
				'td',
				[ 'class' => 'ticketrequest-actions-cell' ],
				TicketRequestUi::actionLink(
					$canViewDetails
						? TicketRequestUi::ticketDetailUrl( (string)$row->tr_public_id )
						: \SpecialPage::getTitleFor( 'TicketCheck' )
							->getLocalURL( [ 'ticket_id' => (string)$row->tr_public_id ] ),
					$this->msg( 'ticketrequest-view-detail' )->text(),
					'view'
				) .
				( $this->getUser()->isAllowed( 'ticketrequest-manage' )
					? TicketRequestUi::actionLink(
						TicketRequestUi::ticketDetailUrl( (string)$row->tr_public_id ) .
							'#ticketrequest-actions',
						$this->msg( 'ticketrequest-view-action' )->text(),
						'edit'
					)
					: '' )
			),
		];
		return Html::rawElement( 'tr', [], implode( '', $cells ) );
	}
}
