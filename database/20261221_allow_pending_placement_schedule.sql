ALTER TABLE internship_placements
    MODIFY supervisor_name varchar(150) DEFAULT NULL,
    MODIFY start_date date DEFAULT NULL,
    MODIFY end_date date DEFAULT NULL,
    MODIFY academic_year varchar(9) DEFAULT NULL;
