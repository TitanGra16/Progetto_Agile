CREATE TABLE corsi (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    tipo_corso ENUM('NORMALE', 'SALA_PESI', 'NUOTO') NOT NULL DEFAULT 'NORMALE',
    descrizione TEXT NOT NULL,
    ora_inizio TIME NOT NULL,
    ora_fine TIME NOT NULL,
    CHECK (ora_fine > ora_inizio),
    CHECK (TIME_TO_SEC(ora_fine) - TIME_TO_SEC(ora_inizio) >= 3600),
    minimo_partecipanti INT UNSIGNED NOT NULL 
        CHECK (minimo_partecipanti > 0),
    max_partecipanti INT UNSIGNED NOT NULL 
        CHECK (max_partecipanti > 0),
        CHECK (minimo_partecipanti <= max_partecipanti),
    sala_id BIGINT UNSIGNED NOT NULL,
    UNIQUE KEY nome_unico (nome),
    CONSTRAINT fk_corsi_sale
        FOREIGN KEY (sala_id) REFERENCES sale(id)
        ON DELETE RESTRICT
) Engine=InnoDB;

CREATE TABLE corsi_giorni (
    corso_id BIGINT UNSIGNED PRIMARY KEY,
    lunedi BOOLEAN NOT NULL DEFAULT FALSE,
    martedi BOOLEAN NOT NULL DEFAULT FALSE,
    mercoledi BOOLEAN NOT NULL DEFAULT FALSE,
    giovedi BOOLEAN NOT NULL DEFAULT FALSE,
    venerdi BOOLEAN NOT NULL DEFAULT FALSE,
    sabato BOOLEAN NOT NULL DEFAULT FALSE,
    domenica BOOLEAN NOT NULL DEFAULT FALSE,
    FOREIGN KEY (corso_id) REFERENCES corsi(id)
) Engine=InnoDB;