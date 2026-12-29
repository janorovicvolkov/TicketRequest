CREATE TABLE ticketrequest_log (
  trl_id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
  trl_ticket INTEGER NOT NULL,
  trl_user INTEGER NOT NULL,
  trl_action TEXT NOT NULL,
  trl_old_status TEXT NULL,
  trl_new_status TEXT NULL,
  trl_comment TEXT NULL,
  trl_created TEXT NOT NULL
);
CREATE INDEX trl_ticket ON ticketrequest_log (trl_ticket);
CREATE INDEX trl_created ON ticketrequest_log (trl_created);
