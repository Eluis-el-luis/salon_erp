-- DEMO-05: SELECT/SHOW only. Run in the authorized HeidiSQL administrative session.
SELECT VERSION() AS version, @@server_uuid AS server_uuid, @@port AS port,
       @@datadir AS datadir, @@sql_mode AS sql_mode,
       @@default_storage_engine AS engine,
       CURRENT_USER() AS administrative_account, CURRENT_ROLE() AS administrative_roles;
SHOW GRANTS FOR CURRENT_USER;
SELECT SCHEMA_NAME, DEFAULT_CHARACTER_SET_NAME, DEFAULT_COLLATION_NAME
FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='salon_demo_202612';
SELECT 'tables_and_views' AS object_type, COUNT(*) AS objects
FROM information_schema.TABLES WHERE TABLE_SCHEMA='salon_demo_202612'
UNION ALL SELECT 'routines', COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA='salon_demo_202612'
UNION ALL SELECT 'events', COUNT(*) FROM information_schema.EVENTS WHERE EVENT_SCHEMA='salon_demo_202612'
UNION ALL SELECT 'triggers', COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA='salon_demo_202612';
SELECT User, Host, account_locked, plugin FROM mysql.user
WHERE User IN ('salon_demo_runtime','salon_demo_schema');
SHOW GRANTS FOR 'salon_demo_runtime'@'127.0.0.1';
SELECT FROM_USER, FROM_HOST, TO_USER, TO_HOST, WITH_ADMIN_OPTION
FROM mysql.role_edges WHERE TO_USER IN ('salon_demo_runtime','salon_demo_schema');
SELECT USER, HOST, DEFAULT_ROLE_USER, DEFAULT_ROLE_HOST
FROM mysql.default_roles WHERE USER IN ('salon_demo_runtime','salon_demo_schema');
-- Only if the preceding account inventory confirms the structural account exists:
-- SHOW GRANTS FOR 'salon_demo_schema'@'127.0.0.1';
