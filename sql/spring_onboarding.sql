CREATE TABLE /*_*/spring_onboarding (
  so_dbname VARCHAR(64) NOT NULL PRIMARY KEY,
  so_state VARBINARY(32) NOT NULL DEFAULT 'pending',
  so_flow VARBINARY(64) NULL,
  so_step VARBINARY(64) NULL,
  so_answers BLOB NULL,
  so_actor VARBINARY(255) NULL,
  so_touched BINARY(14) NOT NULL,
  so_completed BINARY(14) NULL
) /*$wgDBTableOptions*/;

CREATE INDEX /*i*/so_state ON /*_*/spring_onboarding (so_state);
