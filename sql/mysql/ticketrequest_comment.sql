CREATE TABLE ticketrequest_comment (
  trc_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  trc_ticket INT UNSIGNED NOT NULL,
  trc_user BIGINT UNSIGNED NOT NULL,
  trc_comment MEDIUMBLOB NOT NULL,
  trc_created BINARY(14) NOT NULL,
  PRIMARY KEY (trc_id),
  KEY trc_ticket (trc_ticket)
) /*$wgDBTableOptions*/;
