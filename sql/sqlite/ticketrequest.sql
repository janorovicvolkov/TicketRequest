CREATE TABLE ticketrequest (
  tr_id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
  tr_public_id TEXT NOT NULL UNIQUE,
  tr_user INTEGER NOT NULL,
  tr_category TEXT NOT NULL,
  tr_subject TEXT NOT NULL,
  tr_details TEXT NOT NULL,
  tr_status TEXT NOT NULL,
  tr_created TEXT NOT NULL,
  tr_updated TEXT NOT NULL,
  tr_handled_by INTEGER NULL
);
CREATE INDEX tr_status ON ticketrequest (tr_status);
CREATE INDEX tr_user ON ticketrequest (tr_user);
