-- Mandatory after an attempted installation, successful OR failed. Only if the account exists.
-- First prevent new connections. No DROP USER or changes to the runtime account.
ALTER USER 'salon_demo_schema'@'127.0.0.1' ACCOUNT LOCK;
REVOKE SELECT, INSERT, CREATE, ALTER, INDEX, REFERENCES
ON `salon_demo_202612`.* FROM 'salon_demo_schema'@'127.0.0.1';
SHOW GRANTS FOR 'salon_demo_schema'@'127.0.0.1';
SELECT User, Host, account_locked FROM mysql.user
WHERE User='salon_demo_schema' AND Host='127.0.0.1';
SHOW GRANTS FOR 'salon_demo_runtime'@'127.0.0.1';
