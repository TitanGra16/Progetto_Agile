<?php

/**
 * Frammento HTML per la scheda compatta settimanale della disponibilità di un singolo istruttore.
 */

use Ladythelemons\Fitslot\Service\DisponibilitaIstruttoreService;

/** @var array $fasceIstruttore */
/** @var string $nomeIstruttore */
$settimana = array_fill_keys(array_keys(DisponibilitaIstruttoreService::GIORNI), []);
$totaleMinuti = 0;
foreach ($fasceIstruttore as $fascia) {
    $inizio = substr($fascia['ora_inizio'], 0, 5);
    $fine = substr($fascia['ora_fine'], 0, 5);
    $settimana[$fascia['giorno_settimana']][] = $inizio . '–' . $fine;
    $minutiInizio = (int) substr($inizio, 0, 2) * 60 + (int) substr($inizio, 3, 2);
    $minutiFine = (int) substr($fine, 0, 2) * 60 + (int) substr($fine, 3, 2);
    $totaleMinuti += $minutiFine - $minutiInizio;
}
$titoloId = 'istruttore-' . $istruttore['account_id'];
?>
<section class="panel availability-overview-card" aria-labelledby="<?= $titoloId ?>">
    <div class="availability-overview-person">
        <h2 id="<?= $titoloId ?>"><?= htmlspecialchars($nomeIstruttore, ENT_QUOTES, 'UTF-8') ?></h2>
        <p><?= intdiv($totaleMinuti, 60) ?> h<?= $totaleMinuti % 60 ? ' ' . ($totaleMinuti % 60) . ' min' : '' ?> a settimana</p>
        <?php if ($totaleMinuti === 0): ?>
            <span class="availability-empty">Nessuna disponibilità</span>
        <?php endif; ?>
    </div>
    <dl class="availability-text-week">
        <?php foreach (DisponibilitaIstruttoreService::GIORNI as $giorno => $nomeGiorno): ?>
            <div class="availability-text-day">
                <dt><?= htmlspecialchars($nomeGiorno, ENT_QUOTES, 'UTF-8') ?></dt>
                <dd class="<?= $settimana[$giorno] === [] ? 'availability-text-empty' : '' ?>">
                    <?php if ($settimana[$giorno] === []): ?>
                        Non disponibile
                    <?php else: ?>
                        <?php foreach ($settimana[$giorno] as $orario): ?>
                            <span><?= htmlspecialchars($orario, ENT_QUOTES, 'UTF-8') ?></span>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </dd>
            </div>
        <?php endforeach; ?>
    </dl>
</section>
