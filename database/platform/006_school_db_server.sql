-- Platform database: which database server each school's database is on.
--   NULL (the default) - the main server in backend/.env (DB_HOST, DB_PORT, DB_USER, DB_PASS)
--   a name such as 'east' - the server whose address and login are DB_SERVER_EAST_HOST, _PORT,
--                           _USER and _PASS in backend/.env (passwords never go in this table)
-- Moving a school: copy its database to the other server, add that server to .env, then
--   UPDATE schools SET db_server = 'east' WHERE code = 'kings';
-- See docs/database-scaling.md. Run in the platform database (PLATFORM_DB_NAME). Tusome works
-- without this column (every school on the main server), so it can be added at any time.
ALTER TABLE `schools`
  ADD COLUMN `db_server` VARCHAR(40) DEFAULT NULL AFTER `db_name`;
