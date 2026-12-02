-- Workshop list (starter list copied from the IRIA 2027 programme — replace with the IRIA 2028 list).
-- Dates are 3–6 Feb 2028 (Day 1–4).
-- Already imported the old dates? Run:
--   UPDATE workshops SET workshop_date = DATE_ADD('2028-02-03', INTERVAL day_no - 1 DAY); Edit names, dates, slots,
-- fees and seat limits as approved by the committee, then import.
-- fee_usd values are PLACEHOLDERS — set the approved international fee.
-- Select your database (e.g. iria2028) in phpMyAdmin before importing.

INSERT INTO `workshops` (`workshop_name`, `day_no`, `workshop_date`, `slot`, `fee_inr`, `fee_usd`, `seat_limit`, `sort_order`) VALUES
('MSK USG Upper Limb',                              1, '2028-02-03', 'Post Lunch', 1000, 12, 80, 1),
('Fetal Echocardiography',                          1, '2028-02-03', 'Post Lunch', 1000, 12, 80, 2),
('Interventional Radiology',                        1, '2028-02-03', 'Post Lunch', 1000, 12, 80, 3),
('Breast Radiology',                                2, '2028-02-04', 'Post Lunch', 1000, 12, 80, 4),
('MSK USG Lower Limb',                              2, '2028-02-04', 'Post Lunch', 1000, 12, 80, 5),
('Fetal Neurosonography',                           2, '2028-02-04', 'Post Lunch', 1000, 12, 80, 6),
('Interventional Radiology (Day 2)',                2, '2028-02-04', 'Post Lunch', 1000, 12, 80, 7),
('Newer Advances in Liver Imaging',                 2, '2028-02-04', 'Post Lunch', 1000, 12, 80, 8),
('Breast Radiology (Day 3)',                        3, '2028-02-05', 'Pre Lunch',  1000, 12, 80, 9),
('MSK MRI: Shoulder & Elbow',                       3, '2028-02-05', 'Pre Lunch',  1000, 12, 80, 10),
('Obstetrics and Gynaecology Workshop',             3, '2028-02-05', 'Pre Lunch',  1000, 12, 80, 11),
('USG Advances and Small Parts Ultrasound',         3, '2028-02-05', 'Pre Lunch',  1000, 12, 80, 12),
('Cardiac Imaging',                                 3, '2028-02-05', 'Post Lunch', 1000, 12, 80, 13),
('MSK USG IR & Nerves',                             3, '2028-02-05', 'Post Lunch', 1000, 12, 80, 14),
('Obstetrics and Gynaecology Interventions Workshop',3, '2028-02-05', 'Post Lunch', 1000, 12, 80, 15),
('USG Advances and Small Parts Ultrasound (PM)',    3, '2028-02-05', 'Post Lunch', 1000, 12, 80, 16),
('Artificial Intelligence',                         3, '2028-02-05', 'Post Lunch', 1000, 12, 80, 17),
('Breast Radiology (Day 4)',                        4, '2028-02-06', 'Pre Lunch',  1000, 12, 80, 18),
('Doppler',                                         4, '2028-02-06', 'Pre Lunch',  1000, 12, 80, 19),
('MSK MRI: Hip & Knee',                             4, '2028-02-06', 'Post Lunch', 1000, 12, 80, 20);
