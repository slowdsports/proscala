<?php
// Logo del donante del proyecto, a la derecha del encabezado (después del tipo y número del
// documento). $proyDonante: id del proyecto del documento; sin proyecto o sin logo no sale nada
// y el encabezado queda solo con el logo de la organización a la izquierda.
$logoDonante = logoProyectoDataUri($pdo, isset($proyDonante) ? (int)$proyDonante : null);
if ($logoDonante): ?>
    <img src="<?= $logoDonante ?>" class="donante-logo" alt="Donante">
<?php endif;
