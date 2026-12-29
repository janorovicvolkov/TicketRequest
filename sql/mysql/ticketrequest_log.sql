CREATE TABLE ticketrequest_log (
  trl_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  trl_ticket INT UNSIGNED NOT NULL,
  trl_user BIGINT UNSIGNED NOT NULL,
  trl_action VARBINARY(32) NOT NULL,
  trl_old_status VARBINARY(20) DEFAULT NULL,
  trl_new_status VARBINARY(20) DEFAULT NULL,
  trl_comment MEDIUMBLOB DEFAULT NULL,
  trl_created BINARY(14) NOT NULL,
  PRIMARY KEY (trl_id),
  KEY trl_ticket (trl_ticket),
  KEY trl_created (trl_created)
) /*$wgDBTableOptions*/;
