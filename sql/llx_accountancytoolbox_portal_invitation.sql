CREATE TABLE llx_accountancytoolbox_portal_invitation (
  rowid integer AUTO_INCREMENT PRIMARY KEY,
  entity integer NOT NULL DEFAULT 1,
  email varchar(255) NOT NULL,
  firstname varchar(100) DEFAULT NULL,
  lastname varchar(100) DEFAULT NULL,
  cabinet varchar(255) DEFAULT NULL,
  token_hash char(64) NOT NULL,
  permissions varchar(255) NOT NULL DEFAULT 'customer,supplier,download,email,api',
  lang varchar(10) NOT NULL DEFAULT 'fr_FR',
  status smallint NOT NULL DEFAULT 0,
  datec datetime NOT NULL,
  expires_at datetime NOT NULL,
  used_at datetime DEFAULT NULL,
  fk_user_creat integer DEFAULT NULL
) ENGINE=innodb;
