<?php
namespace MediaWiki\Extension\TicketRequest;
use MediaWiki\Exception\PermissionsError;
use MediaWiki\Html\Html;
use MediaWiki\Linker\Linker;
use MediaWiki\MediaWikiServices;
use SpecialPage;
use User;

class SpecialTicketRequestLists extends SpecialPage {
	private const PAGE_SIZES = [ 20, 50, 100, 250, 500 ];

	public function __construct() {
		parent::__construct( 'TicketLists' );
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
		return TicketRequestPermissions::canViewTickets( $user );
	}

	protected function displayRestrictionError() {
		throw new PermissionsError( null, [ 'ticketrequest-permission-denied' ] );
	}

	/** @inheritDoc */
	public function execute( $subPage ): void {
		parent::execute( $subPage );
		$this->getOutput()->addModuleStyles( 'ext.ticketrequest.styles' );
		$this->getOutput()->setPageTitle( $this->msg( 'ticketrequest-lists-title' )->text() );
		$this->getOutput()->addHTML(
			TicketRequestUi::navigation( 'TicketLists', $this->getUser() )
		);
		$request = $this->getRequest();
		$search = mb_substr( trim( $request->getText( 'q', '' ) ), 0, 255, 'UTF-8' );
		$category = $request->getVal( 'category', '' );
		$status = $request->getVal( 'status', '' );
		$pageSize = $request->getInt( 'limit', 20 );
		if ( !in_array( $pageSize, self::PAGE_SIZES, true ) ) {
			$pageSize = 20;
		}
		$page = max( 1, $request->getInt( 'page', 1 ) );
		$filters = TicketRequestPermissions::getTicketScope( $this->getUser() );
		if ( in_array( $category, TicketRequestPermissions::CATEGORIES, true ) ) {
			$filters['tr_category'] = $category;
		} else {
			$category = '';
		}
		if ( in_array( $status, TicketRequestPermissions::STATUSES, true ) ) {
			$filters['tr_status'] = $status;
		} else {
			$status = '';
		}
		if ( $search !== '' ) {
			if ( ctype_digit( $search ) ) {
				$filters['tr_public_id'] = $search;
			} elseif ( TicketRequestPermissions::canViewTicketDetails( $this->getUser() ) ) {
				$db = MediaWikiServices::getInstance()->getDBLoadBalancerFactory()
					->getReplicaDatabase();
				$filters['tr_subject'] = $db->buildLike(
					$db->anyString(),
					$search,
					$db->anyString()
				);
			} else {
				$this->getOutput()->addHTML(
					Html::errorBox( $this->msg( 'ticketrequest-error-search-details' )->escaped() )
				);
				$search = '';
			}
		}
		$this->getOutput()->addHTML( $this->buildSearchForm( $search, $category, $status ) );
		$this->renderTickets( $filters, $search, $category, $status, $page, $pageSize );
	}

	private function buildSearchForm( string $search, string $category, string $status ): string {
		$categoryOptions = Html::element(
			'option',
			[ 'value' => '', 'selected' => $category === '' ],
			$this->msg( 'ticketrequest-filter-all-categories' )->text()
		);
		foreach ( TicketRequestPermissions::CATEGORIES as $option ) {
			$categoryOptions .= Html::element(
				'option',
				[
					'value' => $option,
					'selected' => $option === $category,
				],
				$this->msg( 'ticketrequest-category-' . $option )->text()
			);
		}
		$statusOptions = Html::element(
			'option',
			[ 'value' => '', 'selected' => $status === '' ],
			$this->msg( 'ticketrequest-filter-all-statuses' )->text()
		);
		foreach ( TicketRequestPermissions::STATUSES as $option ) {
			$statusOptions .= Html::element(
				'option',
				[
					'value' => $option,
					'selected' => $option === $status,
				],
				$this->msg( 'ticketrequest-status-' . $option )->text()
			);
		}
		return Html::rawElement(
			'form',
			[
				'method' => 'get',
				'action' => $this->getPageTitle()->getLocalURL(),
				'class' => 'ticketrequest-search-form',
			],
			Html::rawElement(
				'div',
				[ 'class' => 'ticketrequest-search-fields' ],
				Html::rawElement(
					'div',
					[ 'class' => 'ticketrequest-search-control' ],
					Html::rawElement(
						'label',
						[ 'for' => 'ticketrequest-search', 'class' => 'ticketrequest-label' ],
						$this->msg( 'ticketrequest-search-label' )->escaped()
					) .
					Html::input(
						'q',
						$search,
						'search',
						[
							'id' => 'ticketrequest-search',
							'class' => 'ticketrequest-input',
							'maxlength' => 255,
						]
					)
				) .
				Html::rawElement(
					'div',
					[ 'class' => 'ticketrequest-search-control' ],
					Html::rawElement(
						'label',
						[
							'for' => 'ticketrequest-filter-category',
							'class' => 'ticketrequest-label',
						],
						$this->msg( 'ticketrequest-category-label' )->escaped()
					) .
					Html::rawElement(
						'select',
						[
							'name' => 'category',
							'id' => 'ticketrequest-filter-category',
							'class' => 'ticketrequest-input',
						],
						$categoryOptions
					)
				) .
				Html::rawElement(
					'div',
					[ 'class' => 'ticketrequest-search-control' ],
					Html::rawElement(
						'label',
						[
							'for' => 'ticketrequest-filter-status',
							'class' => 'ticketrequest-label',
						],
						$this->msg( 'ticketrequest-check-field-status' )->escaped()
					) .
					Html::rawElement(
						'select',
						[
							'name' => 'status',
							'id' => 'ticketrequest-filter-status',
							'class' => 'ticketrequest-input',
						],
						$statusOptions
					)
				) .
				Html::rawElement(
					'div',
					[ 'class' => 'ticketrequest-search-submit' ],
					Html::element(
						'button',
						[ 'type' => 'submit', 'class' => 'mw-ui-button mw-ui-progressive' ],
						$this->msg( 'ticketrequest-search-submit' )->text()
					)
				)
			)
		);
	}

	private function renderTickets(
		array $filters,
		string $search,
		string $category,
		string $status,
		int $page,
		int $pageSize
	): void {
		$db = MediaWikiServices::getInstance()->getDBLoadBalancerFactory()
			->getReplicaDatabase();
		$total = (int)$db->selectField(
			'ticketrequest',
			'COUNT(*)',
			$filters,
			__METHOD__
		);
		$lastPage = max( 1, (int)ceil( $total / $pageSize ) );
		$page = min( $page, $lastPage );
		$rows = $db->select(
			'ticketrequest',
			[
				'tr_id',
				'tr_public_id',
				'tr_category',
				'tr_subject',
				'tr_status',
				'tr_created',
				'tr_handled_by',
			],
			$filters,
			__METHOD__,
			[
				'ORDER BY' => 'tr_id DESC',
				'LIMIT' => $pageSize,
				'OFFSET' => ( $page - 1 ) * $pageSize,
			]
		);
		$userIds = [];
		foreach ( $rows as $row ) {
			if ( $row->tr_handled_by !== null ) {
				$userIds[] = (int)$row->tr_handled_by;
			}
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
		$body = '';
		foreach ( $rows as $row ) {
			$handlerName = $row->tr_handled_by === null
				? $this->msg( 'ticketrequest-not-handled' )->text()
				: ( $users[(int)$row->tr_handled_by] ?? $this->msg( 'ticketrequest-user-deleted' )->text() );
			$handler = $row->tr_handled_by !== null && isset( $users[(int)$row->tr_handled_by] )
				? Linker::userLink( (int)$row->tr_handled_by, $handlerName )
				: Html::element( 'span', [], $handlerName );
			$canViewDetails = TicketRequestPermissions::canViewTicketDetails( $this->getUser() );
			$subject = $canViewDetails
				? Html::element( 'td', [], $row->tr_subject )
				: Html::element(
					'td',
					[],
					$this->msg( 'ticketrequest-subject-hidden' )->text()
				);
			$viewUrl = $canViewDetails
				? TicketRequestUi::ticketDetailUrl( (string)$row->tr_public_id )
				: SpecialPage::getTitleFor( 'TicketCheck' )
					->getLocalURL( [ 'ticket_id' => (string)$row->tr_public_id ] );
			$view = TicketRequestUi::actionLink(
				$viewUrl,
				$this->msg( 'ticketrequest-view-detail' )->text(),
				'view'
			);
			if ( $this->getUser()->isAllowed( 'ticketrequest-manage' ) ) {
				$view .= TicketRequestUi::actionLink(
					TicketRequestUi::ticketDetailUrl( (string)$row->tr_public_id ) .
						'#ticketrequest-actions',
					$this->msg( 'ticketrequest-view-action' )->text(),
					'edit'
				);
			}
			$cells = [
				Html::element( 'td', [], (string)$row->tr_public_id ),
				Html::rawElement(
					'td',
					[],
					TicketRequestUi::categoryBadge(
						(string)$row->tr_category,
						$this->msg( 'ticketrequest-category-' . $row->tr_category )->text()
					)
				),
				$subject,
				Html::element(
					'td',
					[],
					$this->getLanguage()->userTimeAndDate( $row->tr_created, $this->getUser() )
				),
				Html::rawElement( 'td', [], $this->statusBadge( (string)$row->tr_status ) ),
				Html::rawElement( 'td', [], $handler ),
				Html::rawElement( 'td', [ 'class' => 'ticketrequest-actions-cell' ], $view ),
			];
			$body .= Html::rawElement( 'tr', [], implode( '', $cells ) );
		}
		$params = [ 'q' => $search, 'category' => $category, 'status' => $status, 'limit' => $pageSize ];
		$this->getOutput()->addHTML(
			$this->renderTableToolbar( $total, $page, $lastPage, $pageSize, $params, false )
		);
		if ( $body === '' ) {
			$this->getOutput()->addWikiMsg( 'ticketrequest-no-tickets' );
			return;
		}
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
		$this->getOutput()->addHTML(
			Html::rawElement(
				'div',
				[ 'class' => 'ticketrequest-table-frame ticketrequest-table-wrapper' ],
				$table
			) .
			$this->renderTableToolbar( $total, $page, $lastPage, $pageSize, $params, true )
		);
	}

	private function renderTableToolbar(
		int $total,
		int $page,
		int $lastPage,
		int $pageSize,
		array $params,
		bool $bottom
	): string {
		$pageSizeId = $bottom ? 'ticketrequest-page-size-bottom' : 'ticketrequest-page-size-top';
		$pageOptions = '';
		foreach ( self::PAGE_SIZES as $size ) {
			$pageOptions .= Html::element(
				'option',
				[ 'value' => (string)$size, 'selected' => $size === $pageSize ],
				$this->msg( 'ticketrequest-rows-per-page', $size )->text()
			);
		}
		$selector = Html::rawElement(
			'form',
			[
				'method' => 'get',
				'action' => $this->getPageTitle()->getLocalURL(),
				'class' => 'ticketrequest-page-size',
			],
			Html::hidden( 'q', $params['q'] ) .
			Html::hidden( 'category', $params['category'] ) .
			Html::hidden( 'status', $params['status'] ) .
			Html::rawElement(
				'label',
				[ 'for' => $pageSizeId, 'class' => 'ticketrequest-visually-hidden' ],
				$this->msg( 'ticketrequest-rows-per-page-label' )->text()
			) .
			Html::rawElement(
				'select',
				[
					'name' => 'limit',
					'id' => $pageSizeId,
					'class' => 'ticketrequest-input',
				],
				$pageOptions
			) .
			Html::element(
				'button',
				[ 'type' => 'submit', 'class' => 'mw-ui-button' ],
				$this->msg( 'ticketrequest-apply-page-size' )->text()
			)
		);
		$controls = '';
		foreach ( [
			[ 1, 'first', $page === 1 ],
			[ max( 1, $page - 1 ), 'previous', $page === 1 ],
			[ min( $lastPage, $page + 1 ), 'next', $page >= $lastPage ],
			[ $lastPage, 'last', $page >= $lastPage ],
		] as [ $targetPage, $label, $disabled ] ) {
			$attributes = [ 'class' => 'ticketrequest-page-control' . ( $disabled ? ' is-disabled' : '' ) ];
			if ( !$disabled ) {
				$pageParams = $params;
				$pageParams['page'] = $targetPage;
				$attributes['href'] = $this->getPageTitle()->getLocalURL( $pageParams );
			}
			$controls .= $disabled
				? Html::element( 'span', $attributes, $this->msg( 'ticketrequest-page-' . $label )->text() )
				: Html::element( 'a', $attributes, $this->msg( 'ticketrequest-page-' . $label )->text() );
		}
		$start = $total === 0 ? 0 : ( ( $page - 1 ) * $pageSize ) + 1;
		$end = min( $total, $page * $pageSize );
		return Html::rawElement(
			'div',
			[ 'class' => 'ticketrequest-table-toolbar' ],
			$selector .
			Html::element(
				'span',
				[ 'class' => 'ticketrequest-page-summary' ],
				$this->msg( 'ticketrequest-page-summary', $start, $end, $total )->text()
			) .
			Html::rawElement( 'nav', [ 'aria-label' => $this->msg( 'ticketrequest-pagination' )->text() ], $controls )
		);
	}
	
	private function statusBadge( string $status ): string {
		return TicketRequestUi::statusBadge(
			$status,
			$this->msg( 'ticketrequest-status-' . $status )->text()
		);
	}
}
