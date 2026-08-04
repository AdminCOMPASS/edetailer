-- Run as a MySQL or MariaDB administrator. Change every placeholder password.
CREATE DATABASE IF NOT EXISTS compass_edetailer CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'compass_app'@'localhost' IDENTIFIED BY 'CHANGE_THIS_DATABASE_PASSWORD';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES ON compass_edetailer.* TO 'compass_app'@'localhost';
FLUSH PRIVILEGES;
