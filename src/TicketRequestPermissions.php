<?php
namespace MediaWiki\Extension\TicketRequest;
use User;

class TicketRequestPermissions {
	public const CATEGORIES = [
		'revision-delete',
		'block-appeal',
		'ip-block-exemption',
	];

	public const STATUSES = [ 'open', 'in-progress', 'closed' ];

	private const CREATE_RIGHTS = [
		'revision-delete' => 'ticketrequest-create-revisiondelete',
		'block-appeal' => 'ticketrequest-create-blockappeal',
		'ip-block-exemption' => 'ticketrequest-create-ipbe',
	];

	public static function getCreatableCategories( User $user ): array {
		$categories = [];
		foreach ( self::CREATE_RIGHTS as $category => $right ) {
			if ( $user->isAllowed( $right ) ) {
				$categories[] = $category;
			}
		}
		return $categories;
	}

	public static function canViewTickets( User $user ): bool {
		return $user->isAllowed( 'ticketrequest-view-detail' ) ||
			$user->isAllowed( 'ticketrequest-view-log' ) ||
			$user->isAllowed( 'ticketrequest-manage' );
	}

	public static function canViewAllTickets( User $user ): bool {
		return $user->isAllowed( 'ticketrequest-manage' );
	}

	public static function getTicketScope( User $user ): array {
		return self::canViewAllTickets( $user )
			? []
			: [ 'tr_user' => $user->getId() ];
	}

	public static function canViewTicketDetails( User $user ): bool {
		return $user->isAllowed( 'ticketrequest-view-detail' ) ||
			$user->isAllowed( 'ticketrequest-manage' );
	}
}
