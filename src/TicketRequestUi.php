<?php
namespace MediaWiki\Extension\TicketRequest;
use MediaWiki\Html\Html;
use MediaWiki\Linker\Linker;
use SpecialPage;
use User;

class TicketRequestUi {
	private const ICONS = [
		'view' => '<path d="M5.05 5.036a7 7 0 019.9 0l4.257 4.257v1.415l-4.258 4.256a7 7 0 01-9.9 0L.794 10.708V9.293zm8.485 1.414a5 5 0 00-7.07 0L2.915 10l3.55 3.55a5 5 0 007.07 0l3.55-3.55z"/><circle cx="10" cy="10" r="2.5"/>',
		'edit' => '<path d="m15.4.4 4.2 4.2-3.2 3.2-4.2-4.2zM10.8 5 15 9.2l-8.6 8.6-4.5 1.5-1.2-1.2 1.5-4.5z"/>',
		'search' => '<path d="M8 1a7 7 0 015.605 11.191l5.102 5.102-1.414 1.414-5.102-5.102A7 7 0 118 1m0 2a5 5 0 100 10A5 5 0 008 3"/>',
		'notice' => '<path d="M10 0a10 10 0 100 20 10 10 0 000-20m0 2a8 8 0 110 16 8 8 0 010-16m-1 7h2v6H9zm0-4h2v2H9z"/>',
		'category-revision-delete' => '<path d="M2 0h16v20H2zm2 2v16h12V2zm2 2h3v1H6zm0 2h3v1H6zm0 2h3v1H6zm0 3h8v1H6zm0 2h8v1H6zm0 2h8v1H6zm4-11h4v5h-4z"/>',
		'category-block-appeal' => '<path d="M15 6h4v14h-2.602l-3.75-3H5v-4.12L3.601 14H1V0h14zm0 5H7.352L7 11.281V15h6.35l.275.219L17 17.918V8h-2zm-12 .918 3.375-2.7L6.649 9H13V2H3z"/>',
		'category-ip-block-exemption' => '<path d="M10 1a9 9 0 110 18 9 9 0 010-18M5 9v2h10V9z"/>',
	];

	public static function icon( string $name ): string {
		if ( !isset( self::ICONS[$name] ) ) {
			return '';
		}
		return Html::rawElement(
			'svg',
			[
				'class' => 'ticketrequest-icon cdx-icon',
				'viewBox' => '0 0 20 20',
				'aria-hidden' => 'true',
				'focusable' => 'false',
			],
			self::ICONS[$name]
		);
	}

	public static function actionLink( string $href, string $label, string $icon ): string {
		return Html::rawElement(
			'a',
			[
				'href' => $href,
				'class' => 'ticketrequest-icon-button',
				'aria-label' => $label,
				'title' => $label,
			],
			self::icon( $icon ) .
			Html::element( 'span', [ 'class' => 'ticketrequest-visually-hidden' ], $label )
		);
	}

	public static function statusBadge( string $status, string $label ): string {
		return Html::rawElement(
			'span',
			[
				'class' => 'ticketrequest-status-badge ticketrequest-status-' . $status,
			],
			$label
		);
	}

	public static function categoryBadge( string $category, string $label ): string {
		if ( !in_array( $category, TicketRequestPermissions::CATEGORIES, true ) ) {
			return Html::element( 'span', [], $label );
		}
		return Html::rawElement(
			'span',
			[ 'class' => 'ticketrequest-category-badge ticketrequest-category-' . $category ],
			self::icon( 'category-' . $category ) .
			Html::element( 'span', [], $label )
		);
	}

	public static function logReason( string $reason ): string {
		return Html::element( 'i', [], '(' . $reason . ')' );
	}

	public static function notice( string $title, array $paragraphs ): string {
		$content = Html::rawElement(
			'div',
			[ 'class' => 'ticketrequest-notice-heading' ],
			self::icon( 'notice' ) . Html::element( 'h3', [], $title )
		);
		foreach ( $paragraphs as $paragraph ) {
			$content .= Html::element( 'p', [], $paragraph );
		}
		return Html::rawElement( 'aside', [ 'class' => 'ticketrequest-notice' ], $content );
	}

	public static function ticketDetailUrl( string $ticketId ): string {
		return SpecialPage::getTitleFor( 'TicketDetail', $ticketId )->getLocalURL();
	}

	public static function isValidTicketId( string $ticketId ): bool {
		if ( preg_match( '/^[0-9]{12}$/D', $ticketId ) !== 1 ) {
			return false;
		}
		$month = (int)substr( $ticketId, 4, 2 );
		$sequence = (int)substr( $ticketId, 6, 6 );
		return $month >= 1 && $month <= 12 && $sequence >= 1;
	}

	public static function newTicketId( int $timestamp, int $sequence ): string {
		return gmdate( 'Ym', $timestamp ) . sprintf( '%06d', $sequence );
	}

	public static function navigation(
		string $currentPage,
		User $user,
		?string $ticketId = null
	): string {
		$pages = [];
		if ( TicketRequestPermissions::canViewTickets( $user ) ) {
			$pages = [
				'TicketDashboard' => 'ticketrequest-dashboard-link',
				'TicketLists' => 'ticketrequest-lists-link',
			];
		}
		if (
			$user->isAllowed( 'ticketrequest-view-log' ) ||
			$user->isAllowed( 'ticketrequest-manage' )
		) {
			$pages['TicketLogs'] = 'ticketrequest-log-link';
		}
		if ( $ticketId !== null && TicketRequestPermissions::canViewTicketDetails( $user ) ) {
			$pages['TicketDetail'] = 'ticketrequest-detail-link';
		}
		$items = '';
		foreach ( $pages as $page => $message ) {
			$href = $page === 'TicketDetail' && $ticketId !== null
				? self::ticketDetailUrl( $ticketId )
				: SpecialPage::getTitleFor( $page )->getLocalURL();
			$attributes = [
				'href' => $href,
				'class' => 'ticketrequest-navigation-link' .
					( $page === $currentPage ? ' is-active' : '' ),
			];
			if ( $page === $currentPage ) {
				$attributes['aria-current'] = 'page';
			}
			$item = Html::element( 'a', $attributes, wfMessage( $message )->text() );
			if ( $items !== '' ) {
				$items .= Html::element(
					'span',
					[ 'class' => 'ticketrequest-navigation-separator', 'aria-hidden' => 'true' ],
					' | '
				);
			}
			$items .= $item;
		}
		return Html::rawElement(
			'nav',
			[
				'class' => 'ticketrequest-navigation',
				'aria-label' => wfMessage( 'ticketrequest-navigation-label' )->text(),
			],
			$items
		);
	}
}
