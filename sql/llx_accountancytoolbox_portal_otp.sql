CREATE TABLE llx_accountancytoolbox_portal_otp (
  rowid integer AUTO_INCREMENT PRIMARY KEY,
  entity integer NOT NULL DEFAULT 1,
  fk_account integer NOT NULL,
  code_hash char(64) NOT NULL,
  attempts smallint NOT NULL DEFAULT 0,
  status smallint NOT NULL DEFAULT 0,
  datec datetime NOT NULL,
  expires_at datetime NOT NULL,
  consumed_at datetime DEFAULT NULL,
  ip_hash char(64) DEFAULT NULL
) ENGINE=innodb;
