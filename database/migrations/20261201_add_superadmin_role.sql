-- Keep the role column capable of storing Admin, SuperAdmin and User values.
-- This also converts installations that previously defined role as an ENUM.
ALTER TABLE `users`
    MODIFY COLUMN `role` VARCHAR(20) NOT NULL DEFAULT 'User';
