-- Run ONLY after the read-only preflight is accepted AND absence of this account is confirmed.
-- HeidiSQL will display a newly generated password: keep it private, do NOT share/capture that result.
-- No IF NOT EXISTS: an existing account requires review, not silent reuse.
CREATE USER 'salon_demo_schema'@'127.0.0.1'
IDENTIFIED BY RANDOM PASSWORD ACCOUNT LOCK;
GRANT SELECT, INSERT, CREATE, ALTER, INDEX, REFERENCES
ON `salon_demo_202612`.* TO 'salon_demo_schema'@'127.0.0.1';
SHOW GRANTS FOR 'salon_demo_schema'@'127.0.0.1';
-- Prepare the PRIVATE .env.schema in the independent demo before unlocking for installation.
-- Execute the following only when the installation window is ready:
-- ALTER USER 'salon_demo_schema'@'127.0.0.1' ACCOUNT UNLOCK;
-- SELECT User, Host, account_locked FROM mysql.user WHERE User='salon_demo_schema' AND Host='127.0.0.1';
