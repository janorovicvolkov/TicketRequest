CREATE TABLE ticketrequest_comment (
  trc_id SERIAL NOT NULL PRIMARY KEY,
  trc_ticket INTEGER NOT NULL,
  trc_user BIGINT NOT NULL,
  trc_comment TEXT NOT NULL,
  trc_created CHAR(14) NOT NULL
);
CREATE INDEX trc_ticket ON ticketrequest_comment (trc_ticket);
