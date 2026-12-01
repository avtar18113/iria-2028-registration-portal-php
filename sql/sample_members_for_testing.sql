-- Test members for localhost only. Do NOT import on the live server.
-- Import your real IRIA member list into `member_details` instead
-- (phpMyAdmin > member_details > Import CSV with the same column names).
-- Select your database (e.g. iria2028) in phpMyAdmin before importing.

INSERT INTO `member_details` (`membership_no`, `first_name`, `last_name`, `email`, `mobile`, `country`, `state`, `city`, `pin_code`) VALUES
('IRIA/1001',     'Test',     'Member',    'member.test@example.com',   '919800000001', 'India', 'Delhi',       'New Delhi', '110016'),
('IRIA/PLM/2001', 'Test',     'Provisional','plm.test@example.com',     '919800000002', 'India', 'Maharashtra', 'Mumbai',    '400001'),
('IRIA/EM/3001',  'Test',     'Emeritus',  'emeritus.test@example.com', '919800000003', 'India', 'Karnataka',   'Bengaluru', '560001');
