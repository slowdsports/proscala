<?php
// Final de todos los documentos: hora de generación, descarga en PDF desde el navegador.
// Dentro del proceso completo ($enProceso) lo pone proceso.php una sola vez, al final.
if (!empty($enProceso)) return;
?>
<script src="<?= recurso('assets/vendor/html2pdf/html2pdf.bundle.min.js') ?>"></script>
<script>
<?php
$orientation = (in_array($tipo, ['pl','pb','co']) && empty($esMemoProceso)) || $tipo === 'ccv' ? 'landscape' : 'portrait';
$isMultiPageDoc = ($tipo === 'proceso') || ($sgHasAlim ?? false);
$pdfSelector = $isMultiPageDoc ? '#all-pages' : '.page';
$safeNum     = preg_replace('/[^\w\-]/', '_', "$tipo-$docNum");
$filename    = "Proscala-{$safeNum}.pdf";
?>

// ── Hora local del dispositivo en todos los footers ───────────────
(function() {
  const now = new Date();
  const pad = n => String(n).padStart(2, '0');
  const ts  = pad(now.getDate()) + '/' + pad(now.getMonth() + 1) + '/' + now.getFullYear()
            + ' ' + pad(now.getHours()) + ':' + pad(now.getMinutes());
  document.querySelectorAll('.gen-ts').forEach(el => el.textContent = ts);
})();

const spinSvg = '<svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" style="animation:spin 1s linear infinite"><path d="M12 4V1L8 5l4 4V6c3.31 0 6 2.69 6 6s-2.69 6-6 6-6-2.69-6-6H4c0 4.42 3.58 8 8 8s8-3.58 8-8-3.58-8-8-8z"/></svg>';
const dlSvg   = '<svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z"/></svg>';

// ── html2canvas + text-transform:uppercase pierde los acentos en
// mayúsculas al usar letterRendering con letter-spacing (bug conocido
// de html2canvas). Se resuelve escribiendo el texto ya en mayúsculas
// (JS sí acentúa bien) y desactivando el transform solo durante la captura.
const UPPERCASE_SELECTORS = '.doc-type, .doc-estado, .meta-label, .section-head, .amount-label, .letter-ref, .letter-to strong, .letter-p .emp-name, .obs-label, .memo-lbl';
function fixAccentedUppercase(root) {
  const nodes = root.querySelectorAll(UPPERCASE_SELECTORS);
  const restore = [];
  nodes.forEach(n => {
    restore.push([n, n.textContent, n.style.textTransform]);
    n.textContent = n.textContent.toLocaleUpperCase('es');
    n.style.textTransform = 'none';
  });
  return () => restore.forEach(([n, text, tt]) => { n.textContent = text; n.style.textTransform = tt; });
}

// ── PDF download (single / proceso) ───────────────────────────────
async function downloadPdf() {
  const btn     = document.getElementById('btn-download');
  const toolbar = document.getElementById('toolbar');
  btn.disabled  = true;
  btn.innerHTML = spinSvg + ' Generando…';
  toolbar.style.visibility = 'hidden';

  const el          = document.querySelector('<?= $pdfSelector ?>');
  const isMultiPage = <?= $isMultiPageDoc ? 'true' : 'false' ?>;

  document.body.style.background = '#fff';
  document.body.style.padding    = '0';
  el.style.margin                = '0';
  el.style.boxShadow             = 'none';
  const restoreCase = fixAccentedUppercase(el);

  const opt = {
    margin:      0,
    filename:    '<?= addslashes($filename) ?>',
    html2canvas: { scale: 2, useCORS: true, logging: false, letterRendering: true },
    jsPDF:       { unit: 'mm', format: 'a4', orientation: '<?= $orientation ?>' },
    pagebreak:   { mode: isMultiPage ? 'css' : 'avoid-all' }
  };

  try {
    await html2pdf().set(opt).from(el).save();
  } finally {
    restoreCase();
    document.body.style.background = '';
    document.body.style.padding    = '';
    el.style.margin                = '';
    el.style.boxShadow             = '';
    toolbar.style.visibility = 'visible';
    btn.disabled  = false;
    btn.innerHTML = dlSvg + ' Descargar PDF';
  }
}

// Spinner keyframe
const style = document.createElement('style');
style.textContent = '@keyframes spin { to { transform: rotate(360deg); } }';
document.head.appendChild(style);

<?php if (!empty($esMemoProceso) || !empty($docEditable)): ?>
// ── Documento editable: lo escrito se guarda solo (print.php → impresos_editados) ──────
// Los campos se leen con el mismo "submit" de la plantilla que llena el formulario de Descargar PDF
// (un submit disparado así no envía el formulario). Solo se guardan los campos que el usuario
// cambió (o ya tenía guardados): los demás siguen saliendo de los datos del proceso.
(function () {
  const form = document.getElementById('memo-form');
  const estado = document.getElementById('impreso-estado');
  const restaurar = document.getElementById('impreso-restaurar');
  if (!form || !estado || location.protocol === 'file:') return;
  const url = location.pathname + location.search;
  const token = <?= json_encode(csrfToken()) ?>;
  const leer = () => {
    form.dispatchEvent(new Event('submit', { cancelable: true }));
    const d = {};
    new FormData(form).forEach((v, k) => { if (/^(memo|cp|co|ccv)_/.test(k)) d[k] = String(v); });
    return d;
  };
  const inicial = leer();
  const tocados = new Set(<?= json_encode(array_keys($impresoCampos ?? [])) ?>);
  let ultimo = null, temporizador = null, enCurso = false, pendiente = false;
  const aviso = (t, error) => { estado.textContent = t; estado.classList.toggle('error', !!error); };
  const datos = () => {
    const actual = leer(), cambios = {};
    Object.keys(actual).forEach(k => { if (tocados.has(k) || actual[k] !== inicial[k]) { tocados.add(k); cambios[k] = actual[k]; } });
    return JSON.stringify(cambios);
  };
  const cuerpo = (accion, json) => {
    const fd = new FormData();
    fd.append('_action', accion); fd.append('csrf_token', token);
    if (json !== undefined) fd.append('datos', json);
    return fd;
  };
  async function guardar() {
    clearTimeout(temporizador); temporizador = null;
    if (enCurso) { pendiente = true; return; }
    const json = datos();
    if (json === ultimo || (json === '{}' && ultimo === null && !tocados.size)) return;
    enCurso = true; aviso('Guardando…');
    try {
      const r = await fetch(url, { method: 'POST', body: cuerpo('guardar_impreso', json), headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
      const j = await r.json().catch(() => ({}));
      if (!r.ok || !j.success) throw new Error(j.message || 'No se pudo guardar.');
      ultimo = json; aviso('✓ Cambios guardados'); restaurar.style.display = '';
    } catch (e) {
      aviso('⚠ ' + (e.message || 'No se pudieron guardar los cambios.'), true);
    } finally {
      enCurso = false;
      if (pendiente) { pendiente = false; guardar(); }
    }
  }
  const programar = () => { aviso('Cambios sin guardar…'); clearTimeout(temporizador); temporizador = setTimeout(guardar, 800); };
  document.addEventListener('input', e => { if (e.target.closest && e.target.closest('[data-campo]')) programar(); });
  // Al salir o cambiar de pestaña con algo pendiente: se envía de inmediato
  const alSalir = () => {
    if (!temporizador) return;
    clearTimeout(temporizador); temporizador = null;
    const json = datos();
    if (json !== ultimo) navigator.sendBeacon(url, cuerpo('guardar_impreso', json));
  };
  window.addEventListener('pagehide', alSalir);
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') alSalir(); });
  // Descargar PDF: lo pendiente se guarda también
  form.addEventListener('submit', e => { if (e.isTrusted && temporizador) guardar(); });
  restaurar.addEventListener('click', async () => {
    if (!confirm('¿Quitar los cambios guardados de este documento y volver a los datos del proceso?')) return;
    clearTimeout(temporizador); temporizador = null;
    const r = await fetch(url, { method: 'POST', body: cuerpo('descartar_impreso'), headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    if (r.ok) location.replace(url); else aviso('⚠ No se pudo restaurar el documento.', true);
  });
})();
<?php endif; ?>

// Auto-descarga cuando se llega desde pdf_download.php
if (new URLSearchParams(location.search).get('auto') === '1') {
  window.addEventListener('load', () => setTimeout(downloadPdf, 400));
}
</script>
<!--/email_off--></body>
</html>
