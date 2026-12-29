<?php
namespace MediaWiki\Extension\TicketRequest;
use MediaWiki\Logger\LoggerFactory;
use SpecialPage;
use User;

class TicketRequestNotifications {
	public static function notifyOwnerOfStatusChange(
		int $ownerId,
		string $ticketId,
		string $oldStatus,
		string $newStatus,
		User $actor
	): bool {
		return self::notifyOwner(
			'status',
			$ownerId,
			$ticketId,
			$actor,
			[
				'old-status' => $oldStatus,
				'new-status' => $newStatus,
			]
		);
	}

	public static function notifyOwnerOfComment( int $ownerId, string $ticketId, User $actor ): bool {
		return self::notifyOwner( 'comment', $ownerId, $ticketId, $actor );
	}

	private static function notifyOwner(
		string $event,
		int $ownerId,
		string $ticketId,
		User $actor,
		array $extra = []
	): bool {
		if ( $ownerId === $actor->getId() ) {
			return true;
		}
		if ( !class_exists( '\\EchoEvent' ) ) {
			LoggerFactory::getInstance( 'TicketRequest' )->warning(
				'Echo is not available; ticket owner notification was not sent',
				[ 'ticketId' => $ticketId, 'event' => $event ]
			);
			return false;
		}
		try {
			$notification = \EchoEvent::create( [
				'type' => 'ticketrequest-' . $event,
				'title' => SpecialPage::getTitleFor( 'TicketDetail', (string)$ticketId ),
				'agent' => $actor,
				'extra' => array_merge(
					[
						'recipients' => [ $ownerId ],
						'ticket-id' => $ticketId,
					],
					$extra
				),
			] );
		} catch ( \Throwable $exception ) {
			LoggerFactory::getInstance( 'TicketRequest' )->error(
				'Failed to create a ticket owner notification',
				[
					'exception' => $exception,
					'ticketId' => $ticketId,
					'event' => $event,
				]
			);
			return false;
		}
		if ( $notification === false ) {
			LoggerFactory::getInstance( 'TicketRequest' )->warning(
				'Echo did not create a ticket owner notification',
				[ 'ticketId' => $ticketId, 'event' => $event ]
			);
			return false;
		}
		return true;
	}
}
