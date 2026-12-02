-- Default seed data for GLAD Solar & CCTV Academy

INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
('academy_name', 'GLAD SOLAR & CCTV ACADEMY'),
('academy_subtitle', 'A Vocational Arm of ANAEDO UNIVERSAL SOLUTIONS LTD.'),
('academy_address', 'No. 14 Aba Road by Azikiwe Junction, Umuahia, Abia State'),
('academy_phone', '08032033756, 08033605520'),
('academy_website', 'www.anaedogroup.net'),
('portal_url', ''),
('default_duration', 'four (4) months');

INSERT IGNORE INTO study_centers (name, code, location, next_sequence, is_active) VALUES
('Umuahia', 'GSUM', 'No. 14 Aba Road by Azikiwe Junction, Umuahia, Abia State', 1, 1),
('Nnewi', 'GSNNE', 'Nnewi Study Center, Anambra State', 1, 1),
('Owerri', 'GSOW', 'Owerri Study Center, Imo State', 1, 1);

INSERT IGNORE INTO courses (name, code, default_duration, is_active) VALUES
('Solar Power & Inverter Installation', 'SOLAR', 'four (4) months', 1),
('CCTV & Security Surveillance Systems', 'CCTV', 'four (4) months', 1),
('Solar Power & CCTV Installation', 'SOLAR-CCTV', 'four (4) months', 1),
('Electrical Installation & Renewable Energy', 'ELEC-RE', 'six (6) months', 1);
