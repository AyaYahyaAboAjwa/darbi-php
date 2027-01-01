-- Only students and admins are left. Every admin can do everything, so the role column goes.
-- Teachers could open only their own subjects: their accounts are deleted, not made admins.
-- Their subjects stay.

DELETE FROM password_resets WHERE account_type = 'admin' AND account_id IN (SELECT admin_id FROM admins WHERE role = 'teacher');

DELETE FROM admins WHERE role = 'teacher';

ALTER TABLE admins DROP COLUMN role;
