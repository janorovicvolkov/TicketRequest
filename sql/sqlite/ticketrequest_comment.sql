CREATE TABLE ticketrequest_comment (
  trc_id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
  trc_ticket INTEGER NOT NULL,
  trc_user INTEGER NOT NULL,
  trc_comment TEXT NOT NULL,
  trc_created TEXT NOT NULL
);
CREATE INDEX trc_ticket ON ticketrequest_comment (trc_ticket);
