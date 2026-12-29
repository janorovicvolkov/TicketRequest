<?php
namespace MediaWiki\Extension\TicketRequest;
use SpecialPage;

class TicketRequestEchoPresentationModel extends \EchoEventPresentationModel {
	public function getIconType() {
		return 'edit';
	}

	public function getHeaderMessage() {
		$ticketId = (string)$this->event->getExtraParam( 'ticket-id' );
		if ( $this->event->getType() === 'ticketrequest-status' ) {
			$oldStatus = $this->event->getExtraParam( 'old-status' );
			$newStatus = $this->event->getExtraParam( 'new-status' );
			$oldStatusLabel = $this->msg( 'ticketrequest-status-' . $oldStatus )->text();
			$statusLabel = $this->msg( 'ticketrequest-status-' . $newStatus )->text();
			return $this->getMessageWithAgent( 'notification-header-ticketrequest-status' )
				->params( $ticketId, $oldStatusLabel, $statusLabel );
		}
		return $this->getMessageWithAgent( 'notification-header-ticketrequest-comment' )
			->params( $ticketId );
	}

	public function getSubjectMessage() {
		return $this->getHeaderMessage();
	}

	public function getPrimaryLink() {
		$ticketId = (string)$this->event->getExtraParam( 'ticket-id' );
		return [
			'url' => SpecialPage::getTitleFor( 'TicketCheck' )->getLocalURL(
				[ 'ticket_id' => $ticketId ]
			),
			'label' => $this->msg( 'notification-link-text-ticketrequest' )->text(),
		];
	}
}
