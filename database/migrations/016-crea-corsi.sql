CREATE TABLE corsi (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    ora_inizio TIME NOT NULL,
    durata INT UNSIGNED NOT NULL 
        CHECK (durata >=  60), -- durata in minuti, deve essere maggiore o uguale a 60
    minimo_partecipanti INT UNSIGNED NOT NULL 
        CHECK (minimo_partecipanti > 0),
    max_partecipanti INT UNSIGNED NOT NULL 
        CHECK (max_partecipanti > 0),
        CHECK (minimo_partecipanti <= max_partecipanti),
    sala_id BIGINT UNSIGNED NOT NULL,
    constraint fk_corsi_sale
        FOREIGN KEY (sala_id) REFERENCES sale(id)
        ON DELETE RESTRICT
) Engine=InnoDB;