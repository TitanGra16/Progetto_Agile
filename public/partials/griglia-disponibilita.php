<?php

/**
 * Frammento HTML per il calendario settimanale interattivo delle disponibilità istruttore.
 */

use Ladythelemons\Fitslot\Service\DisponibilitaIstruttoreService;
/** @var array $fasceGriglia */
/** @var bool $grigliaModificabile */
?>
<div class="weekly-calendar" data-weekly-calendar data-editable="<?= $grigliaModificabile ? 'true' : 'false' ?>"
     data-first-slot="<?= DisponibilitaIstruttoreService::PRIMA_FASCIA ?>" data-last-slot="<?= DisponibilitaIstruttoreService::FINE_FASCE ?>" hidden>
    <script type="application/json" data-weekly-data><?= json_encode($fasceGriglia, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
    <p class="weekly-help">
        Tutti i giorni, 05:00–24:00. Fasce intere da 30 minuti: verde se disponibile, scuro se non disponibile.
        <?php if ($grigliaModificabile): ?>
            Puoi usare anche le frecce e il tasto spazio sulla griglia.
        <?php endif; ?>
    </p>
    <div class="weekly-scroll" role="region" aria-label="Disponibilità settimanale, scorri per vedere tutti gli orari" tabindex="0">
        <table class="weekly-table">
            <thead>
                <tr>
                    <th scope="col">Orario</th>
                    <?php foreach (DisponibilitaIstruttoreService::GIORNI as $numero => $giorno): ?>
                        <th scope="col"><?= htmlspecialchars($giorno, ENT_QUOTES, 'UTF-8') ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody data-weekly-body></tbody>
        </table>
    </div>
    <p class="weekly-summary" data-weekly-summary></p>
</div>
