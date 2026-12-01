<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Service;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Ladythelemons\Fitslot\Repository\AbbonamentoRepository;
use Ladythelemons\Fitslot\Repository\AccountRepository;
use Ladythelemons\Fitslot\Repository\RicevutaRepository;
use Ladythelemons\Fitslot\Repository\TipoAbbonamentoRepository;
use Ladythelemons\Fitslot\Repository\UtenteRepository;
use mysqli;
use RuntimeException;

class AcquistoAbbonamentoService
{
    private UtenteRepository $utenti;
    private AccountRepository $account;
    private TipoAbbonamentoRepository $tipi;
    private AbbonamentoRepository $abbonamenti;
    private PagamentoService $pagamenti;
    private RicevutaRepository $ricevute;

    public function __construct(
        private mysqli $connessione,
        ?UtenteRepository $utenti = null,
        ?AccountRepository $account = null,
        ?TipoAbbonamentoRepository $tipi = null,
        ?AbbonamentoRepository $abbonamenti = null,
        ?PagamentoService $pagamenti = null,
        ?RicevutaRepository $ricevute = null
    ) {
        $this->utenti = $utenti ?? new UtenteRepository($connessione);
        $this->account = $account ?? new AccountRepository($connessione);
        $this->tipi = $tipi ?? new TipoAbbonamentoRepository($connessione);
        $this->abbonamenti = $abbonamenti ?? new AbbonamentoRepository($connessione);
        $this->pagamenti = $pagamenti ?? new PagamentoService($connessione);
        $this->ricevute = $ricevute ?? new RicevutaRepository($connessione);
    }

    public function acquista(array $input, ?DateTimeImmutable $dataAcquisto = null): array
    {
        $errori = [];
        foreach (['utente_id', 'tipo_abbonamento_id'] as $campo) {
            $valore = $input[$campo] ?? null;
            if ((!is_string($valore) && !is_int($valore))
                || filter_var($valore, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                $errori[$campo] = 'Seleziona un valore valido.';
            }
        }
        $metodo = is_string($input['metodo_pagamento'] ?? null) ? strtoupper(trim($input['metodo_pagamento'])) : '';
        if (!isset(PagamentoService::METODI[$metodo])) {
            $errori['metodo_pagamento'] = 'Seleziona contanti o carta.';
        }
        $chiave = $input['chiave_acquisto'] ?? null;
        if (!is_string($chiave) || !preg_match('/^[a-f0-9]{64}$/D', $chiave)) {
            $errori['chiave_acquisto'] = 'Riapri il modulo di acquisto e riprova.';
        }
        if ($errori !== []) {
            return $this->errore($errori);
        }

        $utenteId = (int) $input['utente_id'];
        $tipoId = (int) $input['tipo_abbonamento_id'];
        $oggi = ($dataAcquisto ?? new DateTimeImmutable('today', new DateTimeZone('Europe/Rome')))->format('Y-m-d');
        $transazioneAvviata = false;
        try {
            $this->connessione->begin_transaction();
            $transazioneAvviata = true;
            // Serializza gli acquisti dello stesso iscritto, anche se non ha ancora abbonamenti.
            $utente = $this->utenti->trovaPerId($utenteId, true);
            if ($utente === null || !in_array('ISCRITTO', $this->account->trovaRuoli($utenteId), true)) {
                throw new InvalidArgumentException('Seleziona un utente con ruolo iscritto.');
            }
            $piano = $this->tipi->trovaPerId($tipoId, true);
            if ($piano === null || !$piano['attivo']) {
                throw new InvalidArgumentException('Il tipo di abbonamento non è disponibile.');
            }

            $inizio = $oggi;
            $riportati = 0;
            $daTrasferire = [];
            foreach ($this->abbonamenti->elencaPerUtente($utenteId, true) as $precedente) {
                if ($precedente['stato'] !== 'CONFERMATO') {
                    continue;
                }
                if ($precedente['categoria_acquistata'] === 'TEMPO') {
                    if ($precedente['data_scadenza'] <= $oggi) {
                        continue;
                    }
                    if ($piano['categoria'] !== 'TEMPO') {
                        throw new InvalidArgumentException('È già presente un piano temporale attivo o programmato.');
                    }
                    $inizio = max($inizio, $precedente['data_scadenza']);
                    continue;
                }

                if ($precedente['ingressi_residui'] <= 0) {
                    continue;
                }
                $serviziPrecedenti = $precedente['servizi_inclusi'];
                $serviziNuovi = $piano['servizi_inclusi'];
                sort($serviziPrecedenti);
                sort($serviziNuovi);
                if ($piano['categoria'] === 'TEMPO' || $serviziPrecedenti !== $serviziNuovi
                    || $precedente['data_inizio'] > $oggi) {
                    throw new InvalidArgumentException('Gli ingressi residui possono essere sommati solo a piani a ingressi con gli stessi servizi.');
                }
                $riportati += $precedente['ingressi_residui'];
                $daTrasferire[] = $precedente['id'];
            }

            $temporale = $piano['categoria'] === 'TEMPO';
            $ingressi = $piano['categoria'] === 'SINGOLO' ? 1 : $piano['ingressi_totali'];
            $scadenza = $temporale ? $this->calcolaScadenza($inizio, (int) $piano['durata_mesi']) : null;
            foreach ($daTrasferire as $idPrecedente) {
                $this->abbonamenti->trasferisciResidui($idPrecedente);
            }
            $id = $this->abbonamenti->crea([
                'utente_id' => $utenteId, 'tipo_abbonamento_id' => $tipoId,
                'prezzo_concordato' => $piano['prezzo'], 'nome_acquistato' => $piano['nome'],
                'categoria_acquistata' => $piano['categoria'], 'servizi_inclusi' => $piano['servizi_inclusi'],
                'durata_mesi' => $temporale ? $piano['durata_mesi'] : null,
                'data_inizio' => $inizio, 'data_scadenza' => $scadenza,
                'ingressi_iniziali' => $temporale ? null : $ingressi,
                'ingressi_riportati' => $riportati,
                'ingressi_residui' => $temporale ? null : $ingressi + $riportati,
                'stato' => 'CONFERMATO', 'chiave_acquisto' => $chiave,
            ]);
            $pagamento = $this->pagamenti->registra([
                'abbonamento_id' => $id, 'metodo_pagamento' => $metodo,
            ], false);
            if (($pagamento['esito'] ?? null) !== 'ok'
                || !is_int($pagamento['id'] ?? null)
                || $pagamento['id'] < 1) {
                throw new RuntimeException('Pagamento non registrato.');
            }
            $ricevutaId = $this->ricevute->crea(
                $pagamento['id'],
                $utente['nome'],
                $utente['cognome']
            );
            $this->connessione->commit();
            $transazioneAvviata = false;

            return [
                'esito' => 'ok', 'messaggio' => 'Acquisto completato.', 'errori' => [],
                'id' => $id, 'pagamento_id' => $pagamento['id'], 'ricevuta_id' => $ricevutaId,
            ];
        } catch (InvalidArgumentException $errore) {
            return $this->errore(['generale' => $errore->getMessage()]);
        } catch (RuntimeException $errore) {
            if ($errore->getCode() === 1062) {
                return $this->errore(['generale' => 'Questo acquisto è già stato registrato.']);
            }
            return $this->errore(['generale' => 'Acquisto non completato. Riprova più tardi.']);
        } finally {
            if ($transazioneAvviata) {
                $this->connessione->rollback();
            }
        }
    }

    private function calcolaScadenza(string $inizio, int $mesi): string
    {
        if ($mesi < 1) {
            throw new InvalidArgumentException('La durata del piano non è valida.');
        }
        $data = new DateTimeImmutable($inizio);
        $meseArrivo = $data->modify('first day of this month')->modify("+$mesi months");
        $giorno = min((int) $data->format('d'), (int) $meseArrivo->format('t'));

        return $meseArrivo->setDate((int) $meseArrivo->format('Y'), (int) $meseArrivo->format('m'), $giorno)->format('Y-m-d');
    }

    private function errore(array $errori): array
    {
        return [
            'esito' => 'errore', 'messaggio' => 'Acquisto non completato.', 'errori' => $errori,
            'id' => null, 'pagamento_id' => null, 'ricevuta_id' => null,
        ];
    }
}
