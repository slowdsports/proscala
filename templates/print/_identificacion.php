<?php
// Fila de identificación del documento, justo debajo del encabezado (meta-grid de 4 columnas):
// Documento (2 columnas) · Número · Estado, o en lugar del estado un dato propio del documento.
//   $idTipo    tipo de documento ("ORDEN DE COMPRA")
//   $idNumero  número o periodo del documento
//   $idEstado  estado ('' si el documento no tiene)
//   $idExtra   [etiqueta, valor] para la cuarta columna cuando no hay estado (opcional)
$idEstado = $idEstado ?? '';
$idExtra  = $idExtra ?? null;
?>
  <div class="meta-section doc-id">
    <div class="meta-grid cols-4">
      <div class="meta-item" style="grid-column:span 2">
        <div class="meta-label">Documento</div>
        <div class="meta-value doc-type"><?= htmlspecialchars($idTipo) ?></div>
      </div>
      <div class="meta-item">
        <div class="meta-label">Número</div>
        <div class="meta-value doc-number"><?= htmlspecialchars($idNumero) ?></div>
      </div>
      <?php if ($idEstado !== ''): ?>
      <div class="meta-item">
        <div class="meta-label">Estado</div>
        <div class="meta-value"><span class="doc-estado est-<?= htmlspecialchars($idEstado) ?>"><?= htmlspecialchars(ucfirst($idEstado)) ?></span></div>
      </div>
      <?php elseif ($idExtra): ?>
      <div class="meta-item">
        <div class="meta-label"><?= htmlspecialchars($idExtra[0]) ?></div>
        <div class="meta-value"><?= htmlspecialchars($idExtra[1]) ?></div>
      </div>
      <?php endif; ?>
    </div>
  </div>
<?php
unset($idTipo, $idNumero, $idEstado, $idExtra);
