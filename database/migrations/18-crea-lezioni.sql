CREATE TABLE lezioni (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    corso_id BIGINT UNSIGNED NOT NULL,
    data_lezione DATE NOT NULL,
    ora_inizio TIME NOT NULL,
    ora_fine TIME NOT NULL,
    sala_id BIGINT UNSIGNED NOT NULL,
    UNIQUE KEY lezione_unica (corso_id, data_lezione),
    KEY lezioni_per_data (data_lezione),
    CONSTRAINT fk_lezioni_corso
        FOREIGN KEY (corso_id) REFERENCES corsi(id)
        ON DELETE RESTRICT,
    CONSTRAINT fk_lezioni_sala
        FOREIGN KEY (sala_id) REFERENCES sale(id)
        ON DELETE RESTRICT
) ENGINE=InnoDB;
