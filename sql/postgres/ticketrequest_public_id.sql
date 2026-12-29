ALTER TABLE ticketrequest ADD COLUMN tr_public_id VARCHAR(12) NOT NULL;
CREATE UNIQUE INDEX tr_public_id ON ticketrequest (tr_public_id);
