CREATE TABLE ticketrequest_log (
  trl_id SERIAL NOT NULL PRIMARY KEY,
  trl_ticket INTEGER NOT NULL,
  trl_user BIGINT NOT NULL,
  trl_action VARCHAR(32) NOT NULL,
  trl_old_status VARCHAR(20) NULL,
  trl_new_status VARCHAR(20) NULL,
  trl_comment TEXT NULL,
  trl_created CHAR(14) NOT NULL
);
CREATE INDEX trl_ticket ON ticketrequest_log (trl_ticket);
CREATE INDEX trl_created ON ticketrequest_log (trl_created);
