CREATE TABLE ticketrequest (
  tr_id SERIAL NOT NULL PRIMARY KEY,
  tr_public_id VARCHAR(12) NOT NULL UNIQUE,
  tr_user BIGINT NOT NULL,
  tr_category VARCHAR(32) NOT NULL,
  tr_subject VARCHAR(255) NOT NULL,
  tr_details TEXT NOT NULL,
  tr_status VARCHAR(20) NOT NULL,
  tr_created CHAR(14) NOT NULL,
  tr_updated CHAR(14) NOT NULL,
  tr_handled_by BIGINT NULL
);
CREATE INDEX tr_status ON ticketrequest (tr_status);
CREATE INDEX tr_user ON ticketrequest (tr_user);
