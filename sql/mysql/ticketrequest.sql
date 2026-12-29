CREATE TABLE ticketrequest (
  tr_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tr_public_id VARBINARY(12) NOT NULL,
  tr_user BIGINT UNSIGNED NOT NULL,
  tr_category VARBINARY(32) NOT NULL,
  tr_subject VARBINARY(255) NOT NULL,
  tr_details MEDIUMBLOB NOT NULL,
  tr_status VARBINARY(20) NOT NULL,
  tr_created BINARY(14) NOT NULL,
  tr_updated BINARY(14) NOT NULL,
  tr_handled_by BIGINT UNSIGNED DEFAULT NULL,
  PRIMARY KEY (tr_id),
  KEY tr_status (tr_status),
  KEY tr_user (tr_user),
  UNIQUE KEY tr_public_id (tr_public_id)
) /*$wgDBTableOptions*/;
