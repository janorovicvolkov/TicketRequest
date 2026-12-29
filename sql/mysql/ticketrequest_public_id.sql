ALTER TABLE ticketrequest
  ADD tr_public_id VARBINARY(12) NOT NULL,
  ADD UNIQUE KEY tr_public_id (tr_public_id);
