CREATE TABLE llx_accountancytoolbox_portal_account (
  rowid integer AUTO_INCREMENT PRIMARY KEY,
  entity integer NOT NULL DEFAULT 1,
  email varchar(255) NOT NULL,
  firstname varchar(100) DEFAULT NULL,
  lastname varchar(100) DEFAULT NULL,
  cabinet varchar(255) DEFAULT NULL,
  password_hash varchar(255) NOT NULL,
  lang varchar(10) NOT NULL DEFAULT 'fr_FR',
  status smallint NOT NULL DEFAULT 1,
  permissions varchar(255) NOT NULL DEFAULT 'customer,supplier,download,email,api',
  datec datetime NOT NULL,
-- VMYSQL4.1   tms timestamp NULL,
-- VPGSQL8.2   tms timestamp,
  last_login datetime DEFAULT NULL,
  failed_attempts integer NOT NULL DEFAULT 0,
  locked_until datetime DEFAULT NULL,
  fk_user_creat integer DEFAULT NULL
) ENGINE=innodb;
