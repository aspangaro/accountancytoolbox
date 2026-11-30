CREATE TABLE llx_accountancytoolbox_portal_transmission (
  rowid integer AUTO_INCREMENT PRIMARY KEY,
  entity integer NOT NULL DEFAULT 1,
  fk_account integer DEFAULT NULL,
  doc_source varchar(16) NOT NULL,
  fk_document integer NOT NULL,
  doc_type integer NOT NULL DEFAULT 0,
  channel varchar(16) NOT NULL,
  recipient varchar(255) DEFAULT NULL,
  status varchar(16) NOT NULL DEFAULT 'success',
  file_name varchar(255) DEFAULT NULL,
  file_hash char(64) DEFAULT NULL,
  batch_uuid char(36) DEFAULT NULL,
  details text,
  datec datetime NOT NULL
) ENGINE=innodb;
