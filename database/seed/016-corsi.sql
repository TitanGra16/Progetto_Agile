INSERT INTO corsi (nome, tipo_corso, descrizione, ora_inizio, ora_fine, minimo_partecipanti, max_partecipanti, sala_id)
SELECT corso.nome, corso.tipo_corso, corso.descrizione, corso.ora_inizio, corso.ora_fine,
       corso.minimo_partecipanti, corso.max_partecipanti, sala.id
FROM (
    SELECT 'Corso di Yoga' AS nome, 'NORMALE' AS tipo_corso, 'Un corso di yoga per principianti e intermedi.' AS descrizione,
           '09:00:00' AS ora_inizio, '10:30:00' AS ora_fine, 5 AS minimo_partecipanti, 20 AS max_partecipanti,
           'Sala A' AS sala
    UNION ALL
    SELECT 'Corso di Pilates', 'NORMALE', 'Un corso di pilates per migliorare la postura e la forza.',
           '11:00:00', '12:00:00', 5, 15, 'Sala B'
    UNION ALL
    SELECT 'Corso di Spinning', 'NORMALE', 'Un corso di spinning ad alta intensità.',
           '14:00:00', '15:00:00', 5, 20, 'Sala Spinning'
    UNION ALL
    SELECT 'Corso di Nuoto', 'NUOTO', 'Lezioni di nuoto per tutte le età.',
           '16:00:00', '17:00:00', 5, 30, 'Piscina'
    UNION ALL
    SELECT 'Corso di Zumba', 'NORMALE', 'Un corso di zumba per divertirsi e bruciare calorie.',
           '18:00:00', '19:00:00', 5, 20, 'Sala G'
) AS corso
JOIN sale AS sala ON sala.nome = corso.sala;

INSERT INTO corsi_giorni (corso_id, lunedi, martedi, mercoledi, giovedi, venerdi, sabato, domenica)
SELECT id, TRUE, FALSE, TRUE, FALSE, FALSE, FALSE, FALSE
FROM corsi
WHERE nome = 'Corso di Yoga';

INSERT INTO corsi_giorni (corso_id, lunedi, martedi, mercoledi, giovedi, venerdi, sabato, domenica)
SELECT id, FALSE, TRUE, FALSE, TRUE, FALSE, FALSE, FALSE
FROM corsi
WHERE nome = 'Corso di Pilates';

INSERT INTO corsi_giorni (corso_id, lunedi, martedi, mercoledi, giovedi, venerdi, sabato, domenica)
SELECT id, TRUE, FALSE, TRUE, FALSE, TRUE, FALSE, FALSE
FROM corsi
WHERE nome = 'Corso di Spinning';

INSERT INTO corsi_giorni (corso_id, lunedi, martedi, mercoledi, giovedi, venerdi, sabato, domenica)
SELECT id, FALSE, TRUE, FALSE, TRUE, FALSE, TRUE, FALSE
FROM corsi
WHERE nome = 'Corso di Nuoto';

INSERT INTO corsi_giorni (corso_id, lunedi, martedi, mercoledi, giovedi, venerdi, sabato, domenica)
SELECT id, FALSE, FALSE, FALSE, FALSE, TRUE, TRUE, FALSE
FROM corsi
WHERE nome = 'Corso di Zumba';
