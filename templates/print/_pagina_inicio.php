<?php
// Página común de los documentos de una página: barra superior, encabezado (organización a la
// izquierda, logo del donante del proyecto a la derecha) y la fila de identificación del
// documento (tipo, número y estado). Cierra en _pagina_fin.php.
?>
<div class="page">
  <div class="top-bar"></div>

  <!-- Header -->
  <div class="doc-header">
    <?php $orgContacto = true; require __DIR__ . '/_org.php'; ?>
    <?php
    // Proyecto del documento: el filtro de la planilla por proyecto (plp) o el proyecto_id del documento
    $proyDonante = $proyFiltro ?? $doc['proyecto_id'] ?? null;
    require __DIR__ . '/_donante.php'; ?>
  </div>
  <?php
  $idTipo = $title; $idNumero = $docNum; $idEstado = $doc['estado'] ?? '';
  require __DIR__ . '/_identificacion.php'; ?>
