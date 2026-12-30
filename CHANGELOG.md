# Proscala — Historial de versiones

La versión vigente está en el archivo `VERSION` y se muestra en el pie del sistema y en el inicio de sesión.

Formato **MAYOR.MENOR.PARCHE**:
- **MAYOR**: cambios que obligan a reinstalar o migrar datos de forma incompatible.
- **MENOR**: funciones nuevas o cambios visibles para los usuarios.
- **PARCHE**: correcciones que no cambian el uso del sistema.

Cada versión queda registrada en Git con una etiqueta `vX.Y.Z`.

---

## 1.67.0 — 2026-12-30
**Cálculo masivo de prestaciones (STSS): exportación a Excel**
- Botón **Exportar Excel** en `calculo/`: descarga los resultados en .xlsx con los montos como números, el DNI como texto (conserva los ceros a la izquierda) y el total general. La exportación a CSV se mantiene.
- Corregido: el cálculo y la carga de la plantilla de Excel buscaban sus archivos fuera de la carpeta; ahora están en `calculo/src/`.

## 1.66.1 — 2026-12-30
**Memorándum de los procesos: por defecto, la fecha de la solicitud**
- La FECHA del memorándum es la del documento al que corresponde (antes, la del día en que se imprimía). En anticipos, planillas y liquidación de personal, que no guardan fecha de solicitud, es la del día en que se registraron. Se puede seguir cambiando en pantalla, y las fechas ya cambiadas a mano se conservan.

## 1.66.0 — 2026-12-21
**Orden de pago de una orden de compra: la elabora quien creó la orden de compra**
- La orden de pago que se genera al autorizar una orden de compra queda a nombre de quien **creó la orden de compra** ("Elaborado por" en el documento, en el flujo y en Mis solicitudes), y ya no de quien la autorizó. Por eso quien creó la OC no puede revisar ni autorizar esa orden de pago, y puede corregirla mientras nadie la haya revisado.
- Solo para las órdenes de pago nuevas: las ya generadas conservan a quien autorizó la OC. Si la OC no tiene creador registrado (procesos antiguos), se sigue usando a quien la autorizó.
- Las órdenes de pago de los demás procesos (planillas, anticipos, liquidaciones, préstamos, caja chica) no cambian.

## 1.65.1 — 2026-12-18
**Resumen de cotizaciones impreso: en verde solo el proveedor seleccionado**
- En el PDF del resumen y análisis de ofertas, los precios en verde son solo los del proveedor seleccionado (antes se resaltaba el menor precio de cada artículo, de cualquier proveedor). Sin proveedor seleccionado no se resalta ninguno.

## 1.65.0 — 2026-12-18
**Selección manual del proveedor en el resumen de cotizaciones**
- Al ver una cotización, la tarjeta **Selección del proveedor** permite elegir a mano cualquiera de los proveedores que cotizaron (con su total), además de la recomendación del sistema, que se marca con ★ y se aplica con **Usar la recomendación**. También se puede dejar en pendiente.
- Si el proveedor elegido no es el recomendado, la **justificación** es obligatoria.
- Elegir el proveedor es una edición: la ve quien puede editar la cotización, desaparece cuando ya tiene orden de compra y, si estaba revisada, autorizada o rechazada, vuelve a pendiente y se anulan sus aprobaciones (se pide confirmación). Guardar sin cambios no hace nada.

## 1.64.0 — 2026-12-16
**Acceso total sin dejar el puesto**
- En **Usuarios**, la casilla **Acceso total** da a un usuario de cualquier puesto (p. ej. Director Ejecutivo) los mismos permisos que el Administrador: todos los módulos, **Usuarios** y **Roles y Permisos** (organigrama), y revisar, autorizar y corregir los procesos de todos. Conserva su puesto: en el organigrama, en sus procesos y en sus firmas figura como Director Ejecutivo, no como Administrador. Puede haber uno o más por empresa.
- **Empresas**, el respaldo del sistema y la prueba de correo siguen siendo solo del super administrador.
- Los avisos de aprobación le llegan en el nivel de su puesto en el organigrama (sin repetirse en el de los Administradores). En Roles y Permisos aparece entre quienes revisan y autorizan cada puesto.
- La empresa debe conservar al menos un administrador activo, sea por el puesto Administrador o por acceso total. Como al Administrador, la baja de su ficha de empleado no desactiva su usuario: se gestiona en Usuarios.
- Base de datos: columna `usuarios.acceso_total` (la agrega `actualizar_bd.php`).

## 1.63.4 — 2026-12-15
**Al guardar, el sistema abre lo que se acaba de crear o editar**
- Al crear o editar una **orden de compra**, **orden de pago**, **solicitud de compra**, **nota de recepción**, **anticipo de viaje** o **solicitud de gastos / liquidación**, el sistema abre ese documento en lugar de volver al listado general, como ya lo hacían las cotizaciones, actas, planillas, permisos y vacaciones.
- Al guardar un **empleado**, se queda en su ficha.
- Al editar una orden de compra, el aviso dice "Orden de compra actualizada." (antes decía "creada").

## 1.63.3 — 2026-12-14
**Firmas de la solicitud de gastos como las de la orden de compra**
- Las firmas de la solicitud de gastos impresa (y de la liquidación de un anticipo de compra) muestran el paso y el **cargo de la ficha del empleado** que lo dio, con el nombre de la organización debajo, igual que la orden de compra y la orden de pago. Sin cargo registrado o con el paso pendiente: el cargo del beneficiario (o "Solicitante") en la primera firma, Contabilidad y Administrador / Coordinador en las otras.
- La liquidación de viáticos de un viaje no cambia: ya tenía los cargos reales en el formato del donante.

## 1.63.2 — 2026-12-14
**Firmas de la orden de pago como las de la orden de compra**
- Las firmas de la orden de pago impresa muestran el paso y el **cargo de la ficha del empleado** que lo dio (Elaborado / Revisado / Autorizado por · cargo), con el nombre de la organización debajo, igual que la orden de compra. Sin cargo registrado o con el paso pendiente, el cargo genérico del formato (Asistente administrativo, Contabilidad, Administrador / Coordinador).

## 1.63.1 — 2026-12-12
**Documentos impresos sin pie de página**
- Los documentos de `print.php` (y sus PDF) ya no llevan el pie con la organización y el RTN, "Generado el … — Sistema de Administración Proscala" y el tipo y número del documento. La hoja termina con la barra de color; el RTN sigue en el encabezado.

## 1.63.0 — 2026-12-12
**Comprobante de pago de cada empleado junto a su voucher**
- En las planillas de **sueldos**, **asignación** y **beneficios** aprobadas o pagadas, junto al nombre de cada empleado hay un clip 📎 para subir el **comprobante de pago en PDF** (copia del cheque o de la transferencia). Una vez subido se ve con el ícono verde, se puede abrir y quitar (✕); subir otro reemplaza al anterior. Lo sube quien puede ver la planilla, también ya pagada; lo quita o reemplaza quien lo subió o el Administrador.
- Al **Descargar PDF** de los vouchers (de un empleado o de todos), el comprobante de cada empleado va en las hojas que siguen a su voucher. En pantalla se ve debajo de los vouchers. Si un voucher ocupara más de una hoja, los comprobantes van al final, en el orden de los empleados.
- Algunos PDF con compresión moderna no se pueden unir: el sistema lo avisa al subirlo y en la vista del voucher, para imprimirlo aparte.
- Se quitó del voucher el recuadro para pegar la copia del cheque o de la transferencia.
- La planilla de asignación tiene ahora el botón para descargar el voucher de cada empleado.
- Las firmas **Revisado** y **Autorizado** de los vouchers muestran el **cargo de la ficha del empleado** que firmó, en lugar de "Contabilidad" y "Administrador / Coordinador" fijos (el texto fijo queda si no tiene cargo o el paso está pendiente).
- Los comprobantes se guardan como adjuntos de la planilla (no salen en "Documentos adjuntos"). No requiere ejecutar `actualizar_bd.php`.

## 1.62.1 — 2026-12-12
**Cargos reales en las firmas de los formatos de viáticos**
- En la **Solicitud de viáticos y otros gastos de viaje** (anticipo de viaje) y en la **Liquidación de viáticos y otros gastos de viaje**, las firmas de quien revisó y quien autorizó muestran el **cargo de su ficha de empleado**, en lugar de los textos fijos "Contabilidad" y "Administrador/Coordinador". El texto fijo queda solo si el empleado no tiene cargo registrado o si el paso aún no se ha dado.
- La firma del empleado que pide el anticipo muestra su cargo (o su departamento si no tiene cargo); la del consultor sigue diciendo "Consultor externo".

## 1.62.0 — 2026-12-10
**Consultores como solicitantes de una Solicitud de Compra**
- En **Solicitud de Compra**, la lista **Solicitante** ofrece, además de los empleados, a los **consultores con usuario del sistema** (proveedores de categoría Consultor con acceso activo), en su propio grupo *Consultores*.
- El consultor que entra con su usuario pide la solicitud siempre **a su nombre** (no elige a otro), la ve en **Mis solicitudes** y recibe los avisos de su proceso. Para que pueda crearlas, su puesto (Consultor) debe tener el módulo Solicitud de Compra en Roles y Permisos.
- El nombre del consultor sale como solicitante en la lista, el detalle, el tablero, el buscador y los documentos (solicitud de compra, memorándum, orden de compra y acta de recepción), con el cargo "Consultor".
- **Base de datos**: `solicitud_compra.proveedor_id` (el empleado solicitante deja de ser obligatorio). Requiere ejecutar `actualizar_bd.php` (estructura 1.62.0).

## 1.61.0 — 2026-12-09
**Los documentos editables guardan solos lo escrito en pantalla**
- En los documentos que se pueden modificar antes de imprimir (**memorándums** de los procesos, **comprobante de pago**, **resumen de cotizaciones** y **control de combustible**), lo que se escribe se guarda solo, menos de un segundo después de cada cambio, sin botón de guardar. Al volver a abrir el documento (cualquier usuario), sale con esos cambios, y también al descargar el PDF.
- Se guardan solo los campos que se cambiaron; los demás siguen saliendo de los datos del proceso.
- En la barra inferior se ve el estado (*Guardando…*, *✓ Cambios guardados*) y el botón **↺ Restaurar original**, que quita lo guardado.
- Los cambios se guardan como JSON por documento en la tabla nueva `impresos_editados`. El autoguardado no se anota en la bitácora como impresión.
- Requiere ejecutar `actualizar_bd.php` (tabla nueva).

## 1.60.0 — 2026-12-09
**Cuenta bancaria del proyecto y número de transferencia en el comprobante de pago**
- **Proyectos / Donantes**: campo nuevo **No. de cuenta bancaria del proyecto**. Sale en la tarjeta del proyecto y llena el campo **No. cuenta del proyecto** del comprobante de pago de las órdenes de pago de ese proyecto.
- **Orden de pago**: el número se puede escribir también cuando el pago es por **transferencia** (antes solo con cheque). El campo se llama "Número de Cheque" o "Número de Transferencia" según la forma de pago y llena **Número de cheque / transferencia** en el comprobante de pago.
- Requiere ejecutar `actualizar_bd.php` (columna nueva `proyectos.numero_cuenta`).

## 1.59.0 — 2026-12-09
**Comprobante de pago con la copia del cheque o de la transferencia adjunta**
- El **Comprobante de pago** ya no deja el espacio en blanco para pegar la copia del cheque o del comprobante de transferencia: usa los **documentos adjuntos de la orden de pago** como hojas siguientes.
  - Cada foto o imagen adjunta sale en su propia hoja, al imprimir y al descargar el PDF.
  - Los adjuntos en PDF se agregan con sus páginas al usar **Descargar PDF**; en pantalla se ven debajo del comprobante. Si un PDF no se puede unir, la hoja lo avisa para imprimirlo aparte.
  - Sin adjuntos, un aviso en pantalla indica subirlos en Documentos adjuntos de la orden de pago.

## 1.58.2 — 2026-12-09
**Cargos reales en las firmas de la Orden de Compra**
- Corregido: las firmas de la **Orden de Compra** mostraban cargos fijos (Asistente administrativo, Contabilidad, Administrador / Coordinador / Director). Ahora cada firma lleva el **cargo registrado en la ficha del empleado** que hizo ese paso. Si el paso está pendiente o el empleado no tiene cargo, queda el cargo del formato.

## 1.58.1 — 2026-12-08
**Proceso completo de compra con los formatos nuevos**
- Corregido: el **Proceso Completo** de la solicitud de compra seguía con el formato anterior. Ahora cada página (Solicitud de Compra, Orden de Compra y Orden de Pago) es la misma de su impresión individual, con el formato del donante, y cualquier cambio futuro a esos formatos se refleja también aquí.

## 1.58.0 — 2026-12-08
**Memorándums: PARA al superior inmediato; OBJETIVO de la solicitud de compra**
- El **PARA** de los memorándums de los procesos va dirigido al **superior inmediato del solicitante** según el organigrama (Roles y Permisos): la persona del puesto del que depende el suyo, con su cargo. Si ese puesto no tiene a nadie, se sube al siguiente. Sin superior en el organigrama, se mantiene el autorizador del flujo, como antes. En los documentos sin empleado solicitante (orden de compra, orden de pago, planillas), cuenta quien creó el proceso.
- En el memorándum de la **Solicitud de Compra**, el **OBJETIVO** es la **Justificación** de la solicitud (ya no se repite al final del contenido).

## 1.57.0 — 2026-12-07
**Recibos de planilla con todos los campos del voucher del donante**
- Los recibos individuales de las planillas de sueldos (quincena o mensual), de asignación y de beneficios (décimo tercer y cuarto mes) tienen ahora todos los campos del formato del donante *Voucher o comprobante de pago*:
  - Espacio para la copia del cheque o del comprobante de transferencia.
  - Lugar y fecha (la ciudad de la organización y la fecha de pago de la orden de pago de la planilla, o la de la planilla), nombre del empleado con su cargo, monto y **valor en letras**.
  - No. de cuenta del proyecto (línea para llenar a mano: el sistema no la guarda), **número de cheque / transferencia** (de la orden de pago de la planilla), banco y número de cuenta del empleado.
  - **Concepto:** descripción del gasto (el periodo y el número de la planilla), nombre del proyecto (los de su distribución) y línea presupuestaria (la cuenta contable de la orden de pago).
  - **Partida contable** debe / haber con sus totales. En la quincena: quincena bruta al debe; IHSS, RAP, ISR, Credimpulsa y el pago neto (Bancos) al haber. En asignación: la asignación y el pago. En beneficios: el beneficio, la deducción y el pago neto.
  - Firmas en tabla: **Elaborado, Revisado y Autorizado por** (nombre, cargo y firma / sello, del flujo de aprobación de la planilla) y **Recibí conforme** (nombre, DNI y firma del empleado), con la declaración de recibido.
- El desglose del pago pasa a la partida contable y la distribución por proyecto se mantiene; cada recibo sigue cabiendo en una hoja.

## 1.56.0 — 2026-12-07
**Acta de recepción de bienes (nota de recepción) con el formato del donante**
- La nota de recepción tiene ahora su documento en PDF con el formato del donante *Acta de recepción* (Compras / Nota de recepción → ver → **Acta de recepción**; `print.php?tipo=nr`), con el estilo del sistema:
  - Fecha, orden de compra No., teléfono y correo de administración (los de la organización) y el proyecto.
  - **Datos del proveedor:** nombre, dirección, persona de contacto (contacto, teléfono y correo) y fecha de entrega de la orden de compra.
  - **Sobre la solicitud y entrega:** solicitado por (el solicitante de la solicitud de compra y su cargo), fecha y número de la solicitud, lugar de entrega y persona de contacto (quien recibe).
  - Observaciones (las notas de la recepción) y comentarios (línea en blanco).
  - Lo recibido: No., descripción, unidad de medida, cantidad recibida, precio unitario y total.
  - **Comentarios o instrucciones especiales:** recepción parcial o con devolución, artículos recibidos de menos, dañados o incompletos, la observación de cada artículo y la factura del proveedor; junto a los totales: subtotal, impuesto, exento, envío / otros y total.
  - Firmas: fecha de recepción, persona que recibe los bienes por el ejecutor (el receptor de la nota) y persona que entrega los bienes / proveedor.
- La nota de recepción no guarda impuestos: el impuesto, el exento y el descuento salen de la orden de compra en la misma proporción de lo recibido (todo lo pedido: los mismos de la orden). Envío / otros sale en L. 0.00.
- El botón de imprimir de la pantalla sigue igual.
- Formato de muestra: acta de recepción de bienes.

## 1.55.0 — 2026-12-07
**Orden de compra con el formato del donante**
- La impresión de la orden de compra (Compras / Órdenes → Imprimir / PDF) sigue el formato del donante *Orden de compra*, con el estilo del sistema:
  - Fecha, proyecto y correo de administración (el correo de la organización).
  - **Datos del proveedor:** nombre, RTN, dirección, persona de contacto (contacto, teléfono y correo del proveedor) y fecha de entrega.
  - **Sobre la solicitud y entrega:** solicitado por (el solicitante de la solicitud de compra y su cargo), fecha y número de la solicitud, lugar de entrega, persona de contacto (el solicitante) y condiciones de pago.
  - Observaciones (las notas de la orden) y comentarios (línea en blanco).
  - Artículos: No., descripción, unidad de medida (C/U si no tiene), cantidad, precio unitario y total.
  - **Notas** del formato (derecho de devolución y documentos que el proveedor entrega en original a nombre de la organización) junto a los totales: sub-total, importe gravado 15 %, ISV 15 %, otros impuestos (impuesto de turismo), descuentos, envío / otros y total.
  - Firmas Elaborado por (asistente administrativo), Revisado por (Contabilidad) y Aprobado por (Administrador / Coordinador / Director), del flujo de aprobación, con el nombre de la organización.
- El importe gravado es la base del ISV (ISV ÷ 15 %). "Envío / otros" es lo que el total tenga además del sub-total, descuentos e impuestos (normalmente L. 0.00), porque la orden no lo registra aparte.
- Ya no sale la cuenta contable de cada artículo en la impresión.

## 1.54.0 — 2026-12-07
**Resumen y análisis de ofertas con el formato del donante**
- La impresión del resumen de cotizaciones (Compras / Cotizaciones → Imprimir / PDF) sigue el formato del donante *Resumen y análisis de ofertas*, en hoja horizontal y con el estilo del sistema:
  - Encabezado: para qué se está cotizando (y el proyecto), solicitud de compra No. y fecha.
  - Bienes / servicios cotizados: No., descripción, unidad de medida, cantidad requerida y, por cada proveedor, precio unitario y precio total (en verde el menor precio de cada artículo; ✔ el proveedor seleccionado). Siempre salen al menos tres columnas de proveedor, como en el formato.
  - **2** Costos obligatorios (sub-total, exento, 15 % de I.S.V., otros impuestos, descuentos) y costos opcionales (empaque y manipulación, seguro, despacho), con el **total de costos** de cada proveedor.
  - **3** Plazo de entrega (el tiempo de entrega de cada oferta) e información de garantía.
  - **4** Observaciones: por qué se eligió el proveedor (la justificación de la selección).
  - Firmas de los representantes de la comisión de compras: Administración (elaboró), miembro de la comisión (revisó) y Dirección Ejecutiva / Coordinador (autoriza la compra), del flujo de aprobación.
- El sistema no guarda impuestos, descuentos, costos opcionales ni garantía por oferta: se escriben en pantalla antes de imprimir o descargar, y el total de costos se suma solo (sub-total + I.S.V. + otros impuestos + costos opcionales − descuentos; el monto exento es informativo). También se pueden cambiar el plazo de entrega y las observaciones.
- La recomendación automática del sistema (proveedor único y compra por artículo) ya no sale en la impresión; sigue en la pantalla de la cotización.

## 1.53.0 — 2026-12-07
**Solicitud de compra con el formato del donante**
- La impresión de la solicitud de compra (Compras / Solicitudes → Imprimir / PDF) sigue el formato del donante *Solicitud de compras*, con el estilo del sistema y sus cinco secciones numeradas:
  1. Nombre del proyecto.
  2. Presupuesto autorizado (el presupuesto estimado de la solicitud o, si no lo tiene, la suma de las líneas), moneda y cantidad total.
  3. Descripción de los artículos requeridos: cantidad (con su unidad), descripción, precio unitario y total; si hay menos de cuatro líneas, se completan con líneas en blanco.
  4. Financiamiento de la compra: 100 % del proyecto.
  5. Objetivo / descripción general, con la justificación.
- Firmas en tabla: **Solicitado por** (el solicitante, su cargo y la fecha de la solicitud) y **Autorizado por** (quien autorizó en el flujo, o el firmante configurado, con su cargo y la fecha de la autorización), cada uno con su espacio de firma y sello.
- El expediente completo del proceso de compra no cambia.

## 1.52.0 — 2026-12-07
**Memorándum de solicitud de compra**
- El memorándum de la solicitud de compra (Compras / Solicitudes → Memorándum) sigue el formato del donante: asunto "Solicitud de compra", nueva fila **OBJETIVO** ("Especificar y justificar la solicitud de compra"), sin saludo, y un texto con el detalle de lo que se solicita (cantidad, unidad, descripción y precio estimado de cada línea), la fecha en que se requiere y la fecha prevista de entrega, el monto tentativo en números y en letras, el proyecto y la justificación.
- Las fechas requerida y de entrega salen como líneas en blanco porque la solicitud no las guarda; se llenan en pantalla o a mano.
- Como en los demás memorándums, todo se puede cambiar en pantalla antes de imprimir o descargar.
- Los memorándums de cotización, orden de compra y orden de pago no cambian.

## 1.51.0 — 2026-12-07
**Memorándum de liquidación de viáticos**
- El memorándum de la liquidación de un anticipo de viaje (Gastos / Solicitud de gastos → Memorándum) sigue el formato del donante: *Memorándum de liquidación de viáticos*, asunto "Entrega de liquidación de viáticos", sin saludo, y el texto "En referencia al memorándum <anticipo> de fecha <…>, mediante el cual se solicitó la asignación de viáticos correspondientes a la gira realizada en <destino> del <…> al <…>, para presentar informe correspondiente de la liquidación de <persona>. Se adjunta la liquidación de viáticos, factura original e informe de liquidación."
- Como en los demás memorándums, todo se puede cambiar en pantalla antes de imprimir o descargar.
- El memorándum de la solicitud de gastos sin anticipo y de la liquidación de un anticipo para compra no cambia.
- Formato de muestra: memorándum de liquidación de viáticos.

## 1.50.0 — 2026-12-07
**Comprobante de pago de las órdenes de pago**
- Orden de Pago: botón **Comprobante de pago** junto al Memorándum. Abre el formato del donante (voucher o comprobante de pago) con el encabezado y pie de los demás documentos.
- Arriba, el espacio para la copia del cheque o del comprobante de transferencia. Luego lugar y fecha (del pago), nombre del empleado o proveedor, monto, **valor en letras** (p. ej. "VEINTICUATRO MIL OCHOCIENTOS VEINTIDÓS LEMPIRAS CON 75/100"), número de cheque / transferencia, banco y cuenta del beneficiario.
- Concepto: descripción del gasto, proyecto, línea presupuestaria (la cuenta contable de la orden) y la partida contable: el gasto al debe y Bancos al haber, con sus totales.
- Firmas en cuadro: Elaborado por, Revisado por (Contabilidad) y Autorizado por (Administrador / Coordinador) con las personas del flujo de la orden, y Recibí conforme con el nombre y el DNI o RTN del beneficiario.
- Lo que el sistema no guarda (número de cuenta del proyecto, la cuenta del banco en el haber…) se escribe en pantalla, y cualquier dato se puede cambiar antes de imprimir; los totales del debe y el haber se suman solos y "Descargar PDF" lleva lo escrito.
- Nueva función `montoEnLetras()` para montos en letras.
- Formato de muestra: comprobante de pago.

## 1.49.0 — 2026-12-07
**Formato de control de combustible de vehículo**
- Gastos de viaje: los anticipos de viaje tienen un botón **Control de combustible** junto al Memorándum. Abre el formato del donante, en hoja horizontal, con el encabezado y pie de los demás documentos.
- Sale con los datos del anticipo: número de memorándum de solicitud, colaborador, número de identidad, proyecto, y dos recorridos ya escritos (la ida en la fecha de salida y el regreso en la fecha de regreso, de la ciudad de la organización al destino y de vuelta), a 15 km por litro.
- El sistema no guarda el vehículo ni el kilometraje: la marca, placa y color, el kilometraje inicial y final, el costo del litro y las observaciones se escriben en pantalla antes de imprimir, como en el memorándum. Los kilómetros recorridos (final − inicio, o el que se escriba), los litros a reconocer (km ÷ km por litro) y el total a pagar (litros × costo del litro) se calculan solos, con sus totales; "Descargar PDF" lleva lo escrito.
- Nota del plazo de 5 días hábiles para liquidar, y firmas Elaborado por (el colaborador, con su cargo) y Revisado por (quien revisó el anticipo).
- Formato de muestra: control de combustible de vehículo.

## 1.48.0 — 2026-12-07
**Liquidación de un anticipo de viaje con el formato del donante "Liquidación de viáticos y otros gastos de viaje"**
- El PDF de la liquidación de un anticipo de viáticos (Gastos / Solicitud de gastos ligada a un anticipo de viaje) pasa a llamarse *Liquidación de viáticos y otros gastos de viaje*, con el encabezado y pie de los demás documentos.
- Datos del empleado (nombre, cargo, unidad / departamento, categoría N/A, memorándum de solicitud = número del anticipo, proyecto) y datos del viaje (fechas de salida y regreso en dd/mm/aa, destino).
- **Asignación de gastos de viaje por día** según lo gastado: fecha (del… al…), tipo de viático, ciudades de ejecución de funciones, zona (en blanco, para llenarla a mano), asignación diaria, días de viaje y total; alimentación por día y hospedaje por noche.
- **Liquidación de viáticos:** cada concepto con el anticipo recibido y los gastos efectuados, la suma de gastos y la diferencia con relación al anticipo, marcada como *Saldo a favor* (gastó más que el anticipo) o *A reintegrar* (gastó menos).
- Recuadros **Importante** (artículos 10 y 20 del Reglamento de Viáticos y Otros Gastos de Viaje) y **Documentos adjuntos** marcados con X según los gastos: factura de hotel, de combustible, recibo de peajes, otros gastos e informe de gira (si la liquidación tiene el reporte de actividades).
- Firmas del formato: empleado (con su departamento), Contabilidad (quien revisó) y Administrador/Coordinador (quien autorizó).
- La solicitud de gastos sin anticipo, la liquidación de un anticipo para compra y el voucher de alimentación no cambian.

## 1.47.0 — 2026-12-07
**Anticipo de viáticos con el formato del donante "Solicitud de viáticos y otros gastos de viaje"**
- El PDF del anticipo de viáticos pasa a llamarse *Solicitud de viáticos y otros gastos de viaje*, con el encabezado y pie de los demás documentos.
- **Datos del empleado:** nombre, cargo desempeñado, unidad / departamento, categoría del empleado (N/A), memorándum de solicitud (el número del anticipo) y proyecto. Si el beneficiario es un consultor, sale como Proveedor / Consultor.
- **Datos de viaje del empleado:** propósito del viaje, fechas de salida y regreso (dd/mm/aa) y días de viaje.
- **Tabla de viáticos:** tipo de viático, ciudades de ejecución de funciones (el destino), zona (en blanco, para llenarla a mano), monto de asignación diaria, días de viaje y monto de asignación total; alimentación por día, hospedaje por noche y los demás gastos del anticipo. Usa el mismo desglose que el memorándum de solicitud de viáticos.
- "Recibí de <organización> en calidad de Viáticos y Otros Gastos de Viaje, la cantidad de:" con el monto del anticipo, y la **autorización especial** de deducción del sueldo (no sale cuando el beneficiario es un consultor).
- Firmas del formato: nombre y firma del empleado (con su departamento), firma y sello de Contabilidad (quien revisó) y de Administrador/Coordinador (quien autorizó).
- El anticipo para compra y la hoja de solicitud de vehículo no cambian.

## 1.46.1 — 2026-12-07
**Memorándum sin firma al pie**
- Los memorándums de los procesos ya no llevan la línea de firma del empleado al final: se firman arriba, junto al DE.

## 1.46.0 — 2026-12-07
**Memorándum de los procesos con el formato del donante**
- Todos los memorándums siguen el formato de memorando que pide el donante, con el encabezado y pie de los demás documentos: "Memorándum de <documento>" con el número y la fecha del documento; PARA, DE, FECHA, ASUNTO, el saludo "Reciba un cordial y respetuoso saludo.", el contenido y "Atentamente". La fecha pasa del margen derecho al bloque PARA / DE / FECHA / ASUNTO.
- **Memorándum de solicitud de viáticos** (anticipo de viáticos): cuadro con viáticos solicitados (personal, orden de combustible, vehículo y conductor según el anticipo), lugar y fecha de salida, lugar de destino, fecha de retorno, proyecto y motivo de gira, y la tabla *Monto solicitado de viáticos*: alimentación y hospedaje con asignación diaria, días / noches y total, los demás gastos del anticipo y el total de viáticos solicitados.
- Todo el texto del memorándum se puede editar antes de imprimir o descargar, también el saludo y los datos de la gira.

## 1.45.0 — 2026-12-07
**Memorándum de cada proceso**
- Solicitud de compra, cotizaciones, orden de compra, orden de pago, anticipo, solicitud y liquidación de gastos, vacaciones, permisos, planillas (sueldos, asignación, beneficios) y liquidación de personal tienen un botón **Memorándum** junto al PDF.
- El memorándum lleva el mismo encabezado y pie que los demás documentos, con el número del documento y su tipo como referencia. PARA (quien autoriza), DE (quien lo elaboró o solicitó), ASUNTO y el texto se arman con los datos del documento: montos, fechas, proyecto, proveedor, beneficiario…
- Antes de imprimir se puede hacer clic sobre la fecha, PARA, DE, ASUNTO o el texto y cambiarlos; "Descargar PDF" y la impresión del navegador llevan el texto editado. La firma es la de quien envía el memorándum (DE).
- Formatos de muestra: memorándum de solicitud de compra, de anticipo de viáticos y de vacaciones.

## 1.44.0 — 2026-12-02
**Documentos impresos: tipo, número y estado en una fila propia bajo el encabezado**
- El encabezado de todos los documentos queda con el logo y los datos de la organización a la izquierda y el logo del donante del proyecto a la derecha (en blanco si el proyecto no tiene logo o el documento no tiene proyecto).
- El tipo de documento, el número y el estado pasan a una fila de datos debajo del encabezado: Documento · Número · Estado. Los vouchers y recibos sin estado muestran en su lugar el viaje, el concepto, el periodo o el año.
- El diseño es el mismo con o sin logo del donante, también en el PDF que descarga el navegador.

## 1.43.1 — 2026-12-02
**Encabezado con logo del donante más ordenado**
- Con logo del donante, el título del documento se compacta (tipo en dos líneas, número y estado más pequeños) y queda centrado; el logo crece, se centra como el de la organización y se separa del título con una línea fina. Sin logo del donante el encabezado no cambia.

## 1.43.0 — 2026-12-02
**Logo del donante en los documentos impresos de cada proyecto**
- Proyectos / Donantes: cada proyecto puede tener el logo de su donante (PNG, JPG o WEBP, máx. 2 MB). Se elige, cambia o quita en el formulario del proyecto y se ve en su tarjeta.
- En los documentos impresos y PDF de un proyecto con logo, el del donante sale en el extremo derecho del encabezado. El logo de la organización queda a la izquierda, donde estaba. Si el proyecto no tiene logo, o el documento no tiene proyecto, el encabezado no cambia.
- Aplica a los documentos con un solo proyecto: solicitud de gastos, anticipo y liquidación de viaje (con sus vouchers y reportes), solicitud de compra, cotizaciones, orden de compra, orden de pago, proceso completo de compra, planilla de asignación y su recibo, y la planilla por proyecto filtrada a uno. Las planillas y recibos que reparten entre varios proyectos no llevan logo del donante.
- Al cerrar el formulario de proyecto se limpia, para que "Nuevo Proyecto" no traiga los datos del último proyecto editado.
- Base de datos (`actualizar_bd.php`): columna `proyectos.logo`.

## 1.42.0 — 2026-11-25
**Auxiliar de Anticipos: saldos al día con las órdenes de pago y los reintegros**
- El saldo de cada anticipo es ahora: anticipo − liquidado − reintegrado + reembolsado.
  - **Reembolsado:** las órdenes de pago de reembolso de sus liquidaciones, cuando se marcan como **pagadas**, rebajan lo que la empresa le debe al empleado. Las que aún no se pagan se indican como "por pagar".
  - **Reintegrado:** nuevo botón para registrar que el empleado (o consultor) ya devolvió lo que le correspondía: monto, fecha y referencia (recibo o depósito). Si devolvió menos, el resto sigue pendiente. Se puede modificar o quitar, y queda en la bitácora. Quien solo ve sus propias solicitudes no puede registrarlo.
- Nueva columna "Pagado / Reintegrado" y, bajo el anticipo, el número y estado de su orden de pago.
- Las tarjetas muestran solo lo pendiente y cuánto ya se reintegró o pagó. Botón "Solo con saldo pendiente" para ocultar los anticipos saldados.
- Base de datos (`actualizar_bd.php`): columnas `gastos_viaje.reintegro_monto`, `reintegro_fecha`, `reintegro_referencia` y `reintegro_usuario_id`.

## 1.41.0 — 2026-11-23
**Empresa de demostración para presentar el sistema**
- Nuevo `database/crear_empresa_demo.php` (solo en la terminal). Crea la empresa **Fundación Horizonte (DEMO)** igual que Empresas → Nueva (base propia, registro en la base central y accesos) y la llena con unos 10 meses de operación ficticia de una ONG:
  - empleados, usuarios de cada puesto y un consultor;
  - proyectos con presupuesto, proveedores y activos;
  - compras completas, anticipos con vehículo, liquidaciones con reporte de viaje y fotos, reembolsos `-B` y cajas chicas;
  - planillas de sueldos, de asignación y de beneficios;
  - vacaciones, permisos, préstamos, una liquidación laboral, asistencia, memorandos y actas.
- Usa las funciones del sistema para la numeración común y las órdenes de pago automáticas. Cada proceso pasa por el flujo (elaboró, revisó, autorizó) y queda en la bitácora. Algunos quedan pendientes, con sus notificaciones, para mostrar las aprobaciones.
- Todos los datos son inventados y los usuarios no reciben correos. Con `--recrear` se vuelve a crear con fechas al día. Instrucciones en el README (12.7).
- Pruebas: `php tests/ejecutar.php --empresa=<base o RTN>` corre las pruebas con otra empresa. La de recibos propios ya no falla cuando el primer empleado tiene usuario.

## 1.40.1 — 2026-11-23
**Formulario de reporte de viaje más simple**
- Solo lleva la firma "Elaborado por". Ya no incluye las de revisado y autorizado ni el resumen de la liquidación (anticipo, gastos y diferencia), que ya están en la liquidación. El mismo cambio está en sus formatos de Excel y PDF (31).
- Sin cambios en la base de datos.

## 1.40.0 — 2026-11-20
**Vehículo en los anticipos y reporte de viaje en las liquidaciones**
- **Anticipos:** nueva pregunta "¿Requiere vehículo de la organización?". Con "Sí" se habilitan, en el mismo formulario, las fechas de uso (desde y hasta, obligatorias) y una breve descripción. El PDF del anticipo lleva entonces la hoja **Solicitud de vehículo**, y la vista y la lista lo indican.
- **Acta de recepción de vehículo** (nuevo PDF): se imprime desde el anticipo una vez revisado y autorizado. Incluye los datos del solicitante y del uso autorizado, la tabla del vehículo y de entrega/devolución (kilometraje y combustible), los accesorios y el estado del vehículo, todo para llenar a mano, y las firmas de quien entrega, quien recibe y el visto bueno de quien autorizó.
- **Liquidaciones de un anticipo de viaje:** nuevos campos del **Reporte de viaje** (actividades realizadas, resultados obtenidos, observaciones y recomendaciones) y la sección **Registro fotográfico del viaje** para subir fotos al llenar el formulario o después, desde la vista. Las fotos van aparte de los documentos adjuntos.
- **Formulario de reporte de viaje** (nuevo PDF), desde la liquidación: incluye los datos del viaje, el reporte, el resumen de la liquidación y las firmas. Las fotos van en las hojas siguientes (seis por hoja), incrustadas y reducidas para que el PDF no pese de más.
- Carpeta **formatos/**: hay dos documentos nuevos, en Excel y en PDF: 30 (acta de recepción de vehículo) y 31 (formulario de reporte de viaje). El Excel del 31 incluye la hoja "Registro fotográfico" con seis recuadros, y su PDF lleva fotos dibujadas de prueba. Los Excel 06 y 07 (anticipos) traen la hoja "Solicitud de vehículo", que cuenta los días sola, y el PDF 06 también la incluye.
- Base de datos (`actualizar_bd.php`): columnas `gastos_viaje.requiere_vehiculo`, `vehiculo_desde`, `vehiculo_hasta` y `vehiculo_descripcion`, y `solicitud_gastos.reporte_actividades`, `reporte_resultados` y `reporte_observaciones`.
- Pruebas: validación del vehículo (fechas, orden y descripción), el acta solo con el anticipo autorizado, permisos de los documentos nuevos, fotos del reporte separadas de los documentos, y los dos documentos impresos con datos reales.

## 1.39.0 — 2026-11-19
**Caja chica: orden de pago del reembolso al liquidar**
- Al liquidar una caja chica en la que se gastó más que el fondo, se genera una **nueva orden de pago** a nombre del responsable por la diferencia, como en la liquidación de un anticipo de viaje. Lleva el número del proceso con sufijo: fondo `OP26-0012`, reembolso `OP26-0012-B`. Sin fondo, el reembolso es `OP26-0012`. Con saldo a devolver no se genera nada.
- El aviso al liquidar dice cuánto se reembolsará, y el resultado dice qué orden se generó. La liquidación y su orden de pago quedan juntas o ninguna. La caja muestra arriba sus dos órdenes ("Orden de pago" y "Orden de pago del reembolso").
- Si un rango superior corrige una caja liquidada, el reembolso se ajusta, se anula si ya no hay gastos de más o se genera (o reactiva) si ahora los hay, mientras no esté pagado. Con el reembolso pagado, la caja ya no se edita. Que el fondo esté pagado sigue sin cerrarla.
- Base de datos (`actualizar_bd.php`): columna `ordenes_pago.reembolso` (0 en todas las órdenes existentes).
- Pruebas: fondo y reembolso con su número (`-B`), sin duplicar; ajuste, anulación y reactivación al corregir; el reembolso pagado cierra la caja y el fondo pagado no; caja sin fondo y caja con saldo a devolver.

## 1.38.0 — 2026-11-19
**Un solo número por proceso**
- El **Número** de cada documento (p. ej. `GV26-0012` → `SG26-0012` → `OP26-0012`) es el único número del proceso, el mismo en las listas, en la vista del documento y en print.php.
- Se quitó el número de proceso aparte (`P26-…`): la columna "Proceso" de las listas de órdenes de pago, solicitudes de gasto y anticipos; el distintivo "Proceso" junto al título de esos documentos; la línea "Proceso" de la orden de pago, y la casilla "Proceso" de la orden de pago impresa y de su formato en Excel y PDF.
- Al crear una orden de pago desde una liquidación, el aviso indica el número que tendrá la orden (`SG26-0012` → `OP26-0012`).
- Sin cambios en la base de datos: el vínculo interno entre anticipo, liquidación y orden de pago se mantiene, solo deja de mostrarse.

## 1.37.0 — 2026-11-18
**Puestos que revisan los procesos de todos, y formatos en PDF**
- Nueva opción al editar un puesto en Roles y Permisos: **"Revisa los procesos de todos"** (p. ej. Administración, Finanzas o Contabilidad). Todas las personas del puesto pueden revisar, y rechazar mientras espera revisión, los procesos de cualquier puesto, sin importar el organigrama (también los de sus superiores y de otras ramas), aunque no tengan la facultad en Usuarios. No da permiso de autorizar ni de corregir. Se mantienen las reglas: nadie revisa lo suyo y quien revisa no autoriza el mismo proceso.
- Les llegan los avisos de revisar de todos los procesos (primer nivel), no los de autorizar. Roles y Permisos los muestra en "Sus procesos los revisan" de cada puesto, con el distintivo "revisa los de todos"; en Usuarios, "Revisar" aparece marcada y fija para ellos.
- Carpeta **formatos/**: los 29 documentos también en **PDF**, idénticos a los que imprime el sistema y llenos con datos de prueba inventados. `php formatos/generar_pdf.php` los vuelve a generar con una base temporal que borra al terminar.
- Corregido: en muchos documentos de una página, el pie pasaba a una segunda hoja en blanco al imprimir o descargar en PDF (la página medía exactamente la hoja y el redondeo la desbordaba).
- Corregido: los nombres en mayúsculas perdían la tilde en recibos, vouchers y constancias ("MEJíA"), y los títulos de las planillas de beneficios en el pie ("DéCIMO CUARTO MES").
- Base de datos (`actualizar_bd.php`): columna `roles.revisa_todos` (desactivada en todos los puestos).
- Pruebas: con la opción, el puesto revisa lo de cualquiera (también de un superior y de otra rama) y puede rechazar, sin revisar lo suyo, corregir ni autorizar fuera del organigrama; recibe los avisos de revisar y no los de autorizar; sin la opción o con "solo sus solicitudes", no revisa.

## 1.36.0 — 2026-11-17
**Mis recibos de pago**
- Nueva página **Mis recibos de pago** en el menú, para todo usuario vinculado a un empleado: lista sus recibos de las planillas **pagadas** (sueldos, beneficios y asignación) con el neto recibido, y los abre o descarga en PDF.
- Solo su propio recibo: aunque su puesto no tenga acceso a los módulos de planillas, puede abrir el recibo de una planilla pagada en la que aparece, y nada más. No abre la planilla, la planilla por proyecto, otros documentos de ella ni el recibo de un compañero (cambiar el empleado en la dirección responde "No tiene permiso"). Quien tiene acceso a Planillas sigue igual.
- Sin cambios en la base de datos.
- Pruebas: el empleado ve su recibo de la planilla pagada y no el de otro, ni sin filtro de empleado, ni de una planilla no pagada, ni la planilla completa.

## 1.35.0 — 2026-11-17
**Planilla de un solo proyecto**
- En una planilla de sueldos, cada fila del **Resumen por Proyecto** tiene un botón para imprimir la planilla solo de ese proyecto, aislada de los demás, para liquidar al socio (`print.php?tipo=plp&id=…&proyecto=…`).
- Muestra el proyecto en el encabezado, sus empleados con el % y los montos que le corresponden, el total y las firmas, sin el resumen de los otros proyectos. El PDF descargado lleva el código del proyecto en el nombre.
- El botón **Por Proyecto** sigue imprimiendo todos los proyectos.
- Sin cambios en la base de datos.

## 1.34.0 — 2026-11-13
**Los subordinados directos aprueban los procesos de los puestos más altos**
- Antes, lo que creaba la directora ejecutiva solo podía aprobarlo el Administrador, porque la Junta Directiva no usa el sistema.
- Nueva opción al editar un puesto en Roles y Permisos: **"Sus subordinados directos revisan y autorizan sus procesos"**. Con ella, las personas de un puesto que depende directamente de él (p. ej. Administración, bajo Dirección Ejecutiva) pueden revisar, autorizar o rechazar sus procesos, según sus facultades en Usuarios. No pueden corregirlos.
- Se mantienen las reglas del flujo: nadie aprueba lo propio y quien revisa no autoriza el mismo proceso.
- Los avisos y recordatorios de esos procesos les llegan a los subordinados directos. En Usuarios, la lista para elegir a quién revisan o autorizan incluye a su jefe directo, y Roles y Permisos los muestra en "Sus procesos los revisan / autorizan".
- Base de datos (`actualizar_bd.php`): columna `roles.aprueban_subordinados`. Un paso único la activa en Dirección Ejecutiva.
- Pruebas: los subordinados directos revisan, autorizan y reciben los avisos solo con la opción activa, sin corregir; quien no depende directamente del puesto no revisa.

## 1.33.0 — 2026-11-12
**Formatos en Excel de los documentos**
- Nueva carpeta **formatos/** con los 29 documentos que imprime el sistema (print.php) como formatos en blanco de Excel (.xlsx). Respetan el diseño del documento impreso: colores, encabezado con la organización, tipo y número del documento, datos generales, tablas, montos destacados, firmas y pie.
- Las tablas calculan sus totales con fórmulas, las opciones fijas son listas desplegables y el resumen de cotizaciones marca en verde el menor precio de cada artículo y calcula la recomendación.
- `php formatos/generar.php` los vuelve a generar (genéricos o, con `--empresa=<base>`, con el nombre, RTN, dirección, logo y prefijos de una empresa). No usa librerías externas.
- Pruebas: el generador produce libros válidos y los de formatos/ están al día con él.

## 1.32.0 — 2026-11-11
**Borradores automáticos de los formularios**
- Lo que el usuario va llenando en cualquier formulario de un módulo se guarda solo como **borrador**, unos segundos después de cada cambio y de inmediato al cambiar de pantalla o cerrar la página. Ya no se pierde lo escrito si se cierra el navegador, se corta la conexión o vence la sesión.
- Al volver a abrir el formulario, **se rellena con lo que había escrito**, con un aviso y el botón *Descartar borrador*. Se recuperan los campos, las filas de detalle (artículos, gastos…) y las distribuciones por proyecto. Los formularios de ventanas emergentes (por ejemplo, Nuevo usuario) se rellenan al abrirlas.
- Se guarda en el servidor (tabla `borradores`): sirve desde otro equipo. Mientras no llega (sin conexión), queda una copia en el navegador que se sube después.
- Aviso en la pantalla del módulo con los formularios sin terminar (*Continuar* / *Descartar*), y la sección **Formularios sin terminar** en *Mis solicitudes*.
- El borrador se borra al guardar el formulario, al descartarlo o a los 30 días. No se guardan contraseñas, campos ocultos ni archivos adjuntos. El autoguardado no se anota en la bitácora.
- Base de datos (`actualizar_bd.php`): tabla `borradores`.
- Corregido: en los formularios con un campo `id` (por ejemplo, Compras) aparecía el error *f.id.replace is not a function* y no se guardaba el borrador.

## 1.31.0 — 2026-11-11
**Facultades de aprobación por usuario: revisar, autorizar y corregir**
- Quién revisa, quién autoriza y quién corrige ahora se define **por usuario** y no por puesto. Se configura en **Usuarios → Facultades en el flujo de aprobación**. Las tres facultades son independientes:
  - **Revisar**: revisa el proceso, o lo rechaza mientras espera revisión.
  - **Autorizar**: autoriza lo ya revisado, o lo rechaza.
  - **Corregir**: edita un proceso que creó otra persona.
- Cada facultad tiene su **alcance**: *todos los puestos por debajo del suyo* o *solo los usuarios que elija*. Se sigue respetando el organigrama: solo se elige a personas de puestos por debajo del suyo en la misma rama, o colegas si el puesto se revisa entre sí. El sistema no deja guardar a alguien fuera de ese rango.
- **Los avisos y correos siguen las facultades.** El aviso de "pendiente de su revisión" le llega a la persona más cercana por encima de quien creó el proceso que tiene *Revisar* sobre ella. El de "pendiente de su autorización" le llega a quien tiene *Autorizar*. Por ejemplo, una directora ejecutiva que solo autoriza ya no recibe los avisos de revisar. Los recordatorios y el escalamiento siguen la misma regla, y *Mis solicitudes* muestra a quién espera cada paso.
- **Roles y Permisos**: el puesto ya no tiene "Aprueba procesos". Define el rango (organigrama) y la opción *Sus miembros se revisan entre sí*. Las columnas *Sus procesos los revisan* y *Sus procesos los autorizan* muestran quién atiende cada puesto.
- **Delegación**: el delegado ejerce las mismas facultades de quien delegó, con el mismo alcance. Para delegar hay que tener alguna facultad.
- **Migración**: al actualizar, cada usuario de un puesto que aprobaba procesos recibe las tres facultades sobre todos los puestos por debajo, así que nada cambia hasta que se ajusten en Usuarios.
- Base de datos (`actualizar_bd.php`): tablas `usuario_facultades` y `usuario_facultad_usuarios`, y el paso único que asigna las facultades (marca `paso_facultades_usuarios`). La columna `roles.aprueba` queda sin uso.

## 1.30.0 — 2026-11-09
**Corrector ortográfico y operaciones en los campos numéricos**
- **Corrector ortográfico** en todo el sistema: los campos de texto subrayan las palabras mal escritas y ofrecen sugerencias con clic derecho (corrector del navegador, activado en `includes/header.php` y en la página principal). No se aplica a los campos de código, RTN, identidad, teléfono, cuenta bancaria, número de cheque, fechas ni a los buscadores (barra superior y Auditoría). El inicio de sesión y la recuperación de contraseña no cambian.
- **Operaciones en los campos numéricos**: en cualquier campo de cantidad o monto se puede escribir `1500*3`, `200+150-20` o `(10+5)/2`; al pulsar Enter o salir del campo se reemplaza por el resultado y los totales se recalculan. Acepta `+ - * /` (también `x`), paréntesis y comas de miles. El resultado se redondea a los decimales del campo. Enter con una operación solo calcula, sin enviar el formulario. Una operación no válida devuelve el campo a su valor anterior y lo marca en rojo un momento (`assets/js/proscala.js`, `CampoCalc`; se calcula sin `eval`).

## 1.29.0 — 2026-11-04
**Orden de compra sin firma del proveedor**
- La orden de compra impresa ya no incluye el espacio *Nombre, Firma y Sello* del proveedor; solo lleva las firmas de la organización. Aplica a la OC impresa y a su página dentro del expediente del proceso.

## 1.28.0 — 2026-11-04
**Vincular un usuario a su ficha de empleado**
- **Corrección**: quien creaba una caja chica a su propio nombre no podía editarla ("No puede editar un proceso que usted creó…"). El sistema reconoce al responsable por la ficha de empleado vinculada a su usuario, y un usuario creado en Usuarios quedaba sin vincular, salvo que el correo de su ficha coincidiera con el del usuario.
- **Usuarios** tiene el campo **Empleado vinculado**: el administrador elige la ficha de empleado de cada usuario. Al escribir el correo, el formulario sugiere el empleado que tiene ese mismo correo. Un empleado solo puede estar vinculado a un usuario; el sistema avisa si ya es de otro.
- La lista de Usuarios muestra el empleado de cada usuario, o *Sin empleado vinculado*.
- Si alguien sin empleado vinculado intenta editar la caja chica que creó, el mensaje explica que debe vincularse en Usuarios.

## 1.27.0 — 2026-11-04
**Edición de la caja chica**
- **Mientras está abierta**, el responsable la edita en todo momento: los gastos y también el monto del fondo, y su orden de pago se actualiza si aún no está pagada. Lo único que no cambia es quién es el responsable; eso lo hace un rango superior.
- **Una vez liquidada**, el responsable ya no la edita. Solo un rango superior al responsable en el organigrama (o el Administrador) puede corregirla, y el formulario le avisa que está corrigiendo una caja liquidada. Antes, una caja liquidada no la podía editar nadie.
- Con el fondo ya entregado (su orden de pago pagada), el monto del fondo y el responsable siguen sin cambiar, para nadie.
- **Manual de uso** (`README.md`) reescrito como guía completa del funcionamiento actual de cada módulo, incluidos los consultores externos, el guardado de formularios y las herramientas del super administrador.

## 1.26.0 — 2026-11-03
**Proyectos de cada consultor**
- En **Proveedores**, la sección *Consultor* tiene la lista **Proyectos a los que tiene acceso**, donde se eligen uno o varios proyectos. El expediente del consultor también los muestra (tabla nueva `proveedor_proyectos`).
- En sus anticipos, liquidaciones / reembolsos y solicitudes de compra, el consultor solo ve los proyectos que tiene asignados. Si tiene alguno, debe elegirlo, porque "General" ya no aparece. Si no tiene ninguno, solo puede elegir General.
- El servidor también lo valida: rechaza un proyecto que no le está asignado, aunque se envíe a mano. Al editar una solicitud se conserva el proyecto que ya tenía.
- Los demás usuarios siguen viendo todos los proyectos activos.
- Requiere ejecutar `actualizar_bd.php` (estructura 1.26.0).

## 1.25.1 — 2026-11-03
**Botones que no respondían al llegar a una página sin recargar**
- **Corrección**: al abrir una página desde el menú o un enlace (sin recargar el navegador), los botones cuya función es asíncrona fallaban con "… is not defined". Por ejemplo: Guardar en Proveedores, Guardar permisos y puestos en Roles, Guardar en Usuarios, Proyectos, Activos, Presupuesto y Catálogos, Crear en Vacaciones, Permisos, Préstamos y planillas. Con F5 sí funcionaban. Afectaba 29 funciones en 20 páginas; ahora todas las funciones de la página quedan disponibles desde el inicio, aunque otra parte de su código falle (`Nav.ejecutarScripts` en `assets/js/proscala.js`).

## 1.25.0 — 2026-11-03
**Sin registros duplicados por varios clics, y botones que muestran lo que hace el servidor**
- **Seguridad (servidor)**: si un usuario envía exactamente lo mismo dos veces seguidas en el mismo módulo en menos de 10 segundos (p. ej. varios clics en Guardar o Crear), el segundo envío se rechaza sin ejecutar nada, con el aviso "Esta acción ya se envió hace unos segundos y no se repitió", y queda en la bitácora como *Envío repetido bloqueado* (`config/envios.php`, tabla nueva `envios_recientes`).
  - Solo se compara con el último envío del usuario en ese módulo: un envío distinto, o volver a un valor anterior (A → B → A), sí se ejecuta.
  - Si el envío anterior falló (p. ej. faltaba un dato), se puede corregir y reintentar de inmediato.
  - Funciona aunque las peticiones lleguen al mismo tiempo, y los 10 segundos cuentan desde que terminó la anterior.
- **Botones**: al hacer clic en Guardar, Crear, Editar, Eliminar, Autorizar, etc., el botón se deshabilita y cambia a "Agregando…", "Guardando cambios…", "Editando…", "Eliminando…", "Autorizando…"… mientras el servidor procesa. Solo dice "Agregado" / "Cambios guardados" / "Listo" cuando el servidor confirma que se hizo; si falla, vuelve a su texto de inmediato y se muestra el motivo. Presionar Enter en el formulario mientras procesa no lo reenvía (`assets/js/proscala.js`, `BotonEnvio`).
- Requiere ejecutar `actualizar_bd.php` (crea la tabla `envios_recientes`). Mientras no se ejecute, el sistema funciona sin el bloqueo del servidor.

## 1.24.0 — 2026-11-03
**Prueba de correo (herramienta de desarrollador)**
- Nueva página **Prueba de correo** (`prueba_correo.php`), en el menú *Super Administrador* y solo para el super administrador: muestra la configuración del correo saliente del servidor actual (sin la contraseña) y su entorno (PHP, OpenSSL, `mail()`), prueba la conexión al servidor SMTP sin enviar nada y envía un correo de prueba a la dirección indicada.
- Muestra el resultado con el diálogo completo con el servidor SMTP y el error técnico, para diagnosticar fallos (usuario y contraseña ocultos). `enviarCorreo()` acepta un parámetro opcional para devolver ese diálogo.

## 1.23.1 — 2026-11-03
**Las listas desplegables muestran el valor guardado al editar**
- **Corrección**: al editar un registro (p. ej. el banco de un proveedor), algunas listas con buscador aparecían vacías aunque el valor guardado sí estaba elegido (se veía al abrirlas). Ahora toda lista con buscador se actualiza sola cuando el formulario se llena o se reinicia por código, en todo el sistema (`assets/js/proscala.js`).
- En Proveedores, un banco guardado que ya no está en el catálogo de bancos se conserva en la lista al editar.

## 1.23.0 — 2026-11-03
**Expediente digital de los proveedores**
- **Expediente del proveedor** (`proveedores.php?action=expediente`), como el de los empleados: sus datos y sus documentos clasificados por categoría (Identificación / DNI, RTN, Antecedentes penales y policiales, Hoja de vida, Títulos y certificados, Contrato de servicios y adendas, Escritura / registro mercantil y permisos, Solvencias y constancias, Cuenta bancaria, Otros). Se sube desde la computadora, con la cámara del celular o arrastrando los archivos.
- En la lista de proveedores, el botón de la carpeta abre el expediente y una etiqueta muestra cuántos documentos tiene. Al crear o editar un proveedor se pueden elegir documentos que se suben al guardar, y el formulario enlaza a su expediente.
- Solo lo ve quien tiene el módulo Proveedores (información personal: el consultor no ve su propio expediente).
- Pruebas automáticas: la del expediente cubre ahora empleados y proveedores (y elige un usuario que ya cambió su contraseña inicial para probar el acceso denegado).

## 1.22.0 — 2026-11-03
**Consultores con usuario: piden sus propios anticipos y liquidaciones**
- **Proveedores: categoría Consultores**. Al elegirla, el formulario pide el número de identidad y ofrece **"Darle usuario para entrar al sistema"**: su usuario es el correo del proveedor; con contraseña inicial (mínimo 8 caracteres, letras y números) la cambia al entrar, y sin ella recibe por correo el enlace para crearla (con botón para reenviarlo). La lista muestra si el consultor tiene acceso, si está pendiente de activar o si se le quitó. Quitar el acceso, dar de baja al proveedor o cambiarle la categoría desactiva su usuario.
- **Puesto Consultor** en Roles y Permisos (bajo Administración, "solo sus propias solicitudes"), con los módulos Anticipos y Liquidaciones / Reembolsos; su jerarquía y permisos se ajustan como los de cualquier puesto.
- El consultor entra a **Mis solicitudes**, pide anticipos y liquidaciones siempre a su nombre (no puede elegir a otro beneficiario), ve solo los suyos, recibe los avisos de sus procesos y de sus órdenes de pago, y firma como "Elaborado por" en sus documentos.
- En Usuarios del Sistema se distingue el usuario de un consultor. La alta rápida de proveedores también ofrece la categoría Consultor (el acceso se da después en Proveedores).
- **Base de datos**: `proveedores.identidad`, la categoría `consultor` y `usuarios.proveedor_id`; el puesto Consultor se crea una sola vez. Requiere ejecutar `actualizar_bd.php` (estructura 1.22.0).
- Pruebas automáticas: 44 (1 nueva: del alta del consultor con acceso a que pide su anticipo y solo ve lo suyo).

## 1.21.0 — 2026-11-03
**Anticipos y liquidaciones para proveedores o consultores**
- **Anticipos a proveedores o consultores**: en Anticipos y en Liquidaciones / Reembolsos el beneficiario puede ser un **empleado** o un **proveedor / consultor** (para consultores que no son empleados y necesitan viáticos). La lista de proveedores permite dar de alta uno nuevo sin salir del formulario. La liquidación de un anticipo toma siempre el beneficiario del anticipo, y al elegir al proveedor se liga sola a su anticipo pendiente, igual que con un empleado.
- La **orden de pago** automática (y la manual desde la liquidación) se emite al proveedor con sus datos bancarios. Las listas, la vista, los PDF (anticipo, liquidación y voucher de alimentación, con RTN en lugar de identidad), el Auxiliar de Anticipos, el dashboard y la búsqueda muestran al proveedor.
- **Base de datos**: `gastos_viaje` y `solicitud_gastos` tienen `proveedor_id` y el empleado deja de ser obligatorio. Requiere ejecutar `actualizar_bd.php` (estructura 1.21.0).
- Pruebas automáticas: 43 (1 nueva: anticipo y liquidación a nombre de un proveedor, con su orden de pago); la del paso único de octubre ya no depende de si la base lo aplicó.

## 1.20.0 — 2026-11-02
**Correcciones: dashboard, orden de las compras, constancias, correos y listas**
- **Dashboard**: la gráfica "Gastos vs. Pagos" (que comparaba lo mismo dos veces) pasa a **Egresos por tipo, últimos 6 meses**: una barra por mes con lo pagado o aprobado en órdenes de pago, dividido en Compras, Viáticos y gastos, Planillas y Otros, con el total del mes al pasar el cursor. Nuevas tablas **Anticipos recientes** y **Solicitudes de gastos recientes** junto a las de compras y órdenes de pago; cada una solo aparece a quien tiene acceso a su módulo.
- **Compras: la orden de pago va antes de la nota de recepción**. La cadena del proceso queda Solicitud → Cotización → Orden de Compra → Orden de Pago → Nota de Recepción, y la nota de recepción solo se registra sobre una orden de compra que ya tiene su orden de pago (no anulada): la lista de órdenes de compra de la recepción solo trae esas, al guardar se valida, y el botón "Nota Recepción" de la orden de compra se activa cuando existe la orden de pago.
- **Constancias** firmadas por el empleado que las genera (nombre y cargo del usuario en sesión) en lugar de una firma fija.
- **Correos visibles con Cloudflare**: las páginas marcan su contenido con `<!--email_off-->` para que Cloudflare no reemplace los correos por `[email protected]` (`cdn-cgi/l/email-protection`), que dejaba de verse al navegar entre páginas.
- **Primer ingreso**: tras cambiar la contraseña inicial, el sistema lleva a la página de inicio del usuario (el dashboard) y no al sitio público.
- **Listas**: por defecto se ordenan por la columna **Número**, del mayor al menor (orden natural), así el último proceso creado aparece primero.
- Pruebas automáticas: 42 (1 nueva: la nota de recepción exige orden de pago vigente).

## 1.19.0 — 2026-10-30
**Cadena del proceso completa en todos los documentos**
- **Cadena del proceso en todos los documentos** (`config/cadena.php`, `includes/cadena_proceso.php`): desde cualquier documento se ven todos los de su mismo proceso, con el actual resaltado y enlaces a los demás. Compras: Solicitud → Cotización → Orden(es) de Compra → **Nota(s) de Recepción** → Orden(es) de Pago; viáticos: Anticipo → Liquidación / Reembolso → Orden(es) de Pago; planillas, liquidaciones laborales, préstamos y caja chica: el proceso → su Orden de Pago. Ahora también en Cotizaciones, Nota de Recepción, Anticipos, las planillas, Liquidaciones, Préstamos y Caja Chica. Un paso con varios documentos los muestra todos (p. ej. una orden de compra por proveedor en la compra por artículo; antes solo aparecía una) y las órdenes de pago anuladas no se muestran. En el celular los pasos se acomodan en varias filas.
- Pruebas automáticas: 41 (2 nuevas: la cadena es la misma desde cualquier documento, y la muestran todos los módulos).

## 1.18.0 — 2026-10-30
**Flujo de aprobación en las planillas y las liquidaciones laborales**
- **Flujo de aprobación en las planillas y las liquidaciones laborales**: Planillas de Sueldos, de Asignación y de Beneficios, y Liquidaciones, tienen ahora el panel Creado → Revisado → Autorizado en lugar del botón "Aprobar" de un solo paso, con las mismas reglas que los demás procesos (revisión antes de autorizar, jerarquía, nadie aprueba lo propio, delegaciones, avisos, recordatorios y escalamiento; quien la generó la corrige hasta la primera revisión). Autorizar la deja aprobada y genera su orden de pago, como antes; "Marcar pagada" solo es posible una vez aprobada. Una planilla anulada ya no muestra el flujo.
- Los documentos impresos de las planillas firman con las personas reales del flujo; las aprobadas antes de esta versión conservan sus firmantes configurados.
- Generar una planilla de sueldos registra quién la generó y avisa a quienes deben revisarla.

## 1.17.0 — 2026-10-30
**Flujo de aprobación en cotizaciones y notas de recepción**
- **Flujo de aprobación en todo el proceso de compra**: el **Resumen de Cotizaciones** y la **Nota de Recepción** tienen ahora el panel Creado → Revisado → Autorizado, como la solicitud, la orden de compra y la de pago (y los anticipos y liquidaciones, que ya lo tenían). Con las mismas reglas: revisión antes de autorizar, jerarquía del organigrama, nadie aprueba lo propio, delegaciones, avisos, recordatorios y escalamiento, y el creador edita hasta la primera revisión. La cotización autorizada queda aprobada y lista para crear la orden de compra (reemplaza el botón "Aprobar" de un solo paso) y puede rechazarse con motivo; en la nota de recepción, revisar y autorizar no cambian su estado (completa, parcial o devolución). El PDF del resumen de cotizaciones lleva las tres firmas del flujo.
- La prueba de reglas vigila que todo proceso con flujo muestre su panel.

## 1.16.0 — 2026-10-29
**Anular planillas (en lugar de borrarlas)**
- **Anular una planilla** (botón **Anular** al verla, con motivo): se conserva con su detalle como constancia, pero deja de contar en los reportes, en el dashboard y en la regla del mes, así que su período se puede volver a generar (p. ej. pagar con una planilla mensual un mes que se había empezado por quincenas). Sus órdenes de pago aún no pagadas se anulan; una ya pagada se conserva, porque ese dinero salió. Una anulada ya no se edita ni cambia de estado, y editar un empleado no la toca. La anula quien puede corregirla; si está pagada, solo el Administrador, con aviso de no pagar dos veces el mismo período. El motivo queda en las notas y en la bitácora.
- `actualizar_bd.php`, **una sola vez y solo en AHDECO** (pedido expreso): **anula** las planillas quincenales de octubre 2026 (antes las borraba, 1.15.1) para pagar ese mes con una planilla mensual. Sus órdenes de pago aún no pagadas se anulan; la ya pagada se conserva. Queda en la bitácora y una marca impide que se repita.
- Pruebas automáticas: 38 (2 nuevas: la anulación única de octubre, en una transacción que se revierte, y anular una quincena y generar la mensual de punta a punta).
- Base de datos (`actualizar_bd.php`): estado `anulada` en `planilla_periodos`; el índice único (año, mes, quincena) pasa a ser un índice normal: la regla del período la aplica el sistema, que ignora las anuladas.

## 1.15.1 — 2026-10-29
**Octubre 2026 de AHDECO con planilla mensual**
- Corregido: al no poder generar una planilla (p. ej. el mes ya tiene planilla quincenal y se pidió una mensual), la pantalla decía "Error de conexión" en lugar del motivo.
- `actualizar_bd.php`, una sola vez y solo en AHDECO: borraba las planillas quincenales de octubre 2026 con sus órdenes de pago. **Reemplazado en 1.16.0 antes de ejecutarse en producción: ahora se anulan, no se borran.**

## 1.15.0 — 2026-10-29
**Expediente digital del empleado**
- **Expediente digital del empleado** (Empleados → editar): documentos de la persona clasificados por categoría (Identificación, Contrato y adendas, Hoja de vida, Títulos y certificados, Antecedentes, Constancias y referencias, Evaluaciones de desempeño, Acciones de personal, Salud y seguros, Planillas y pagos, Otros). Se elige la categoría y se suben archivos, se toma una foto con el celular o se arrastran; se muestran agrupados por categoría, con vista previa y descarga. Al registrar un empleado nuevo también se pueden adjuntar (cada archivo con su categoría) y se suben al guardar. La lista de empleados indica cuántos documentos tiene cada expediente. Solo lo ven y completan quienes tienen acceso al módulo Empleados; quitar un documento: quien lo subió o el Administrador. Queda en la bitácora. Usa el mismo sistema de documentos adjuntos de los procesos (`config/adjuntos.php` → `EXPEDIENTES`).
- Pruebas automáticas: 36 (1 nueva: expediente digital de punta a punta, incluido el acceso).
- Base de datos (`actualizar_bd.php`): columna `adjuntos.categoria`.

## 1.14.2 — 2026-10-29
**Permiso y Vacaciones con 3 firmas**
- Corregido: los documentos de **Permiso** y **Vacaciones** llevaban 4 firmas (Solicitado por, Elaborado por, Revisado por, Autorizado por). Ahora 3: Solicitado por (el empleado), Revisado por y Autorizado por. Revisados todos los documentos impresos: ninguno pasa de 3 firmas de la organización (la Orden de Compra lleva aparte la del proveedor). La prueba de documentos impresos lo vigila.

## 1.14.1 — 2026-10-29
**Ícono de Proscala en las pestañas del navegador**
- **Ícono de Proscala en las pestañas del navegador** (y al agregar el sistema a la pantalla de inicio del celular), en todas las páginas: sistema, página principal, inicio de sesión, activar cuenta / restablecer contraseña, documentos impresos, página de error y `actualizar_bd.php` (`includes/favicon.php`). Generado desde `assets/images/icono.png` (el original, 1254 px): `favicon.ico` (16, 32 y 48 px) y `favicon-32/192.png` con las esquinas transparentes, y `apple-touch-icon.png` (180 px, con fondo: iOS redondea solo).
- La prueba de las páginas sin sesión revisa también el ícono y sus archivos.
- Sin cambios en la base de datos.

## 1.14.0 — 2026-10-28
**El responsable de la caja chica registra sus gastos día a día**
- **El responsable de una caja chica la edita** mientras esté abierta, para registrar y corregir los gastos día a día, aunque la haya creado él. No la elimina ni cambia el monto del fondo ni el responsable: eso lo hace un superior.
- Corregido: al pagarse la orden de pago de una caja chica (el fondo que se entrega al responsable) la caja quedaba bloqueada para todos, justo cuando empiezan los gastos. Ahora solo la cierra la liquidación; con el fondo pagado, el monto del fondo y el responsable ya no cambian, pero los gastos sí.
- Pruebas automáticas: 35 (1 nueva: edición de la caja chica por su responsable).
- Sin cambios en la base de datos.

## 1.13.0 — 2026-10-28
**Colegas del mismo puesto se revisan entre sí (cima del organigrama y Administración)**
- Corregido: un proceso creado por alguien de un puesto en la cima del organigrama (que aprueba y no depende de nadie, p. ej. Administrador) no lo podía revisar ni corregir nadie: "solo un puesto superior a Administrador…", y no hay ninguno. Ahora ahí los colegas del mismo puesto se revisan, autorizan y corrigen entre sí (nunca lo propio).
- **"Sus miembros se revisan entre sí"** (Roles y Permisos → editar puesto): lo mismo para cualquier puesto que apruebe procesos, aunque no esté en la cima. Activado para **Administración** (en las empresas existentes, `actualizar_bd.php` lo activa una vez; si después se desactiva, se respeta). En la tabla de puestos, "Sus procesos los aprueban" muestra a los colegas cuando aplica. En los demás puestos la regla no cambia.
- Base de datos (`actualizar_bd.php`): columna `roles.aprueba_colegas`.

## 1.12.0 — 2026-10-28
**Cuadro comparativo de cotizaciones por artículo y recomendación de compra**
- **Cuadro comparativo de cotizaciones por artículo**: las cotizaciones ya no se registran con un monto global por proveedor sino como se ve cada cotización: una fila por artículo (cargados de la solicitud de compra, editables, se pueden agregar más) y una columna por proveedor con el precio unitario de cada uno; vacío = no lo cotizó. El total de cada proveedor se calcula solo y el menor precio de cada artículo se marca en verde mientras se escribe. Las cotizaciones anteriores se siguen viendo con su monto global; al editarlas se cargan los artículos de su solicitud.
- **Recomendación del sistema**: el **proveedor único** más barato entre los que cotizaron todos los artículos (o, si ninguno, el que más cubre) y la **compra por artículo**, cada artículo al mejor precio, con el ahorro y los proveedores que requiere. Avisa si el proveedor seleccionado no es el recomendado.
- **Orden de compra desde la cotización con los precios cotizados** (antes, los estimados de la solicitud): botón por cada proveedor de la recomendación; en la compra por artículo, la orden lleva solo los artículos que le tocan a ese proveedor.
- El **PDF del resumen** muestra el cuadro artículo × proveedor (precio unitario y total de cada línea), los totales, la cobertura, las condiciones y la recomendación.
- Pruebas automáticas: 33 (3 nuevas): la recomendación, la cotización por artículo de punta a punta (guardar, ver, PDF y orden de compra) y la sintaxis del JavaScript de los formularios (`node --check`).
- Base de datos (`actualizar_bd.php`): tablas `cotizaciones_items` y `cotizaciones_precios`.

## 1.11.0 — 2026-10-28
**Resumen de cotizaciones en PDF, edición por el creador y correcciones de guardado**
- **Resumen de Cotizaciones en PDF** (botón **PDF Resumen** al ver una cotización): la solicitud de compra de referencia y lo que se pidió, el cuadro comparativo de las ofertas de la menor a la mayor (condiciones, tiempo de entrega y diferencia con la menor), el proveedor seleccionado (con aviso si no es la menor oferta), la justificación y las firmas Elaborado por / Aprobado por. Reemplaza el botón que imprimía la pantalla.
- **Quien crea una solicitud puede editarla** mientras nadie la haya revisado, autorizado ni rechazado (Solicitud de Compra, Anticipos, Liquidaciones / Reembolsos, Vacaciones, Permisos, Orden de Compra y Orden de Pago). Con el primer paso del flujo ya no puede, y la corrección vuelve a ser de un rango superior, como antes. Esa edición del creador no genera avisos de "proceso corregido": para los aprobadores sigue igual de pendiente.
- Corregido (desde 1.9.0): en los formularios de Nuevo / Editar de varios módulos (entre ellos Solicitud de Compra) Guardar no guardaba nada. El botón Excel de las listas fallaba cuando la lista no estaba en la página, el error cortaba el script del módulo y el formulario se enviaba sin AJAX: la página se recargaba y la bitácora registraba la acción como correcta, sin mensaje ni número. `initDataTable` ya no hace nada si la tabla no existe.
- Un formulario abierto antes de cerrar sesión y volver a entrar (por ejemplo en otra pestaña) ya no se pierde: si el token de seguridad venció, el sistema toma el vigente y reenvía solo; si aun así falla, muestra el motivo, y la bitácora registra "Token de seguridad vencido o inválido" (antes, sin explicación).
- Corregido: Solicitud de Compra, Cotizaciones, Orden de Compra, Nota de Recepción y Anticipos mostraban "Error" sin el motivo cuando no se podía guardar.
- Las páginas con sesión se envían siempre como "no guardar en caché" (también para la caché de LiteSpeed del hosting): una página guardada y servida a otra sesión llevaría un token de seguridad ajeno.
- `actualizar_bd.php` (desde el navegador) avisa si la dirección `url` de `proscala_config.php` no es la del sistema: con una dirección equivocada, los enlaces de los correos (activar la cuenta, restablecer la contraseña) llevan a otro sitio.
- Corregido: `actualizar_bd.php` decía "Todo está al día" aunque no hubiera podido revisar alguna base; ahora avisa cuántas fallaron.
- **Pruebas automáticas**: 30 (2 nuevas): token de seguridad vencido y edición por quien creó el proceso; la de documentos impresos incluye el resumen de cotizaciones.
- Sin cambios en la base de datos.

## 1.10.0 — 2026-10-28
**Agregar desde las listas, catálogo contable en Excel y planillas mensuales**
- **Agregar desde la lista desplegable**: en las listas de proveedores (Cotizaciones, Orden de Compra, Orden de Pago, Nota de Recepción, Activos), bancos (Empleados, Proveedores, Orden de Pago), cargos y departamentos (Empleados) aparece al pie "Agregar … nuevo". Abre un modal con lo esencial (lo escrito en la búsqueda pasa al nombre), lo guarda sin salir del formulario y lo deja seleccionado. Si ya existe uno con ese nombre (o RTN, en proveedores) se selecciona ese en lugar de duplicarlo. Lo puede usar quien tenga acceso a algún módulo que use la lista (`alta_rapida.php`).
- **Catálogo contable desde Excel** (Catálogos → Catálogo contable): botón **Plantilla Excel** (columnas fijas, Código como texto, listas desplegables de Tipo y Activa) y descarga del catálogo actual en el mismo formato. **Importar Excel** revisa el archivo completo antes de escribir: solo acepta un libro .xlsx real (no CSV, .xlsm ni otros archivos renombrados, sin entidades externas), hasta 5 MB y 5000 cuentas, con los encabezados exactos de la plantilla; valida cada celda, códigos repetidos, cuentas padre y ciclos, y lista los errores por fila y columna. Sin errores, se aplica en una sola transacción: las cuentas se identifican por código (se crean o actualizan) y, si se marca, las que no vienen en el archivo se desactivan (nunca se borran). Cada empresa importa en su propia base.
- **Planillas quincenales o mensuales** (el módulo pasa a llamarse **Planillas de Sueldos**): al generar se elige el tipo. Cada empleado lleva 15 días (quincenal) o 30 (mensual, mes comercial); quien ingresó durante el período lleva solo los días desde su ingreso y quien ingresa después no entra. El sueldo es sueldo mensual / 30 × días, y los días se corrigen en la planilla (máximo 15 o 30). Las deducciones de cada empleado siguen configurándose por quincena: la planilla mensual las toma al doble. Un mes se paga con una planilla mensual o con sus dos quincenas, no ambas. Documentos, recibos y la orden de pago indican el tipo.
- Corregido: las solicitudes de compra del dashboard abrían el formulario de una solicitud nueva (el enlace llevaba el número en vez del id), y las órdenes de pago del dashboard no tenían enlace. Además, en cualquier proceso, un enlace con el número (`?action=ver&id=SC26-0201`) ahora lleva al proceso, y uno que no existe vuelve a la lista con un aviso en vez de mostrar el formulario.
- Voucher de alimentación de la liquidación de un anticipo: ya no lleva las firmas Elaborado / Revisado / Autorizado; solo la del empleado que recibe el viático.
- Corregido: en Cotizaciones, los nombres de proveedor de las filas agregadas no se escapaban.
- **Pruebas automáticas**: 28 (7 nuevas): alta rápida, plantilla e importación del catálogo contable (incluidos archivos que no son la plantilla), días de las planillas quincenales y mensuales, y enlaces a procesos.
- Base de datos (`actualizar_bd.php`): columna `planilla_periodos.tipo` (las planillas existentes quedan como quincenales).

## 1.9.0 — 2026-10-27
**Búsqueda, Mis solicitudes, delegación, recordatorios, Excel y pruebas automáticas**
- **Búsqueda global** en la barra superior (Ctrl + K o "/"). Encuentra procesos por número o texto, y también empleados, proveedores, activos, proyectos y módulos. Respeta los permisos: solo busca en los módulos que el usuario puede abrir y, si su puesto solo ve sus propias solicitudes, solo encuentra las suyas. Las listas aceptan `?buscar=` para llegar ya filtradas.
- **Mis solicitudes**: lo que cada usuario creó o está a su nombre, con el estado, en qué paso va y a quién espera, el motivo si se rechazó, y botones para crear solicitudes. Es la página de inicio de quien solo ve sus propias solicitudes.
- **Delegación de aprobaciones** (Mi Perfil): quien aprueba procesos delega en otra persona por un rango de fechas (máximo 90 días). El delegado aprueba con la jerarquía y el acceso a módulos de quien delegó, y queda "en nombre de" esa persona. No puede aprobar lo que creó quien delegó ni autorizar lo que esa persona revisó. Recibe también los avisos.
- **Recordatorios y escalamiento** (`cron/recordatorios.php`, diario): a los días configurados se recuerda a quien le toca aprobar; después se avisa al siguiente nivel del organigrama, y luego al siguiente. Cada aviso se envía una vez por paso; los procesos históricos no generan avisos. Los días se configuran en **Configuración**.
- **Exportar a Excel** (.xlsx real, sin librerías externas): botón en todas las listas (las filas filtradas, de todas las páginas) y en las tablas de Reportes Financieros, con los montos como números. Queda en la bitácora.
- **Pruebas automáticas** (`php tests/ejecutar.php`): 21 pruebas que cubren la sintaxis, la instalación limpia de los esquemas, la base al día, la zona horaria, el despliegue, la jerarquía, la delegación, las notificaciones, los recordatorios, la OP atómica, el bloqueo por IP, el respaldo semanal, Excel, las páginas principales, los 26 documentos impresos y los permisos de la búsqueda. La carpeta `tests/` no se despliega.
- Corregido: la configuración de una empresa podía usarse para otra cuando un proceso recorre varias empresas (cron).
- Base de datos (`actualizar_bd.php`): tablas `delegaciones` y `recordatorios`, configuración `recordatorio_dias` y `escalamiento_dias`.

## 1.8.0 — 2026-10-27
**Seguridad, despliegue y base de datos**
- **Zona horaria**: MySQL usa la misma hora que PHP (Honduras) en cada conexión. Fechas de creación, bitácora, notificaciones y vencimientos ya no dependen de la zona del servidor de base de datos.
- **Despliegue que borra archivos viejos**: `.cpanel.yml` usa `rsync --delete`. El servidor queda igual al repositorio, incluido el borrado de los archivos eliminados en versiones anteriores. Los datos del servidor están protegidos en `.deployfilter`.
- **`actualizar_bd.php`**: actualiza la base central y la de cada empresa sin borrar datos. Crea las tablas, columnas e índices que falten según los esquemas y aplica los pasos propios de cada versión. Primero muestra lo pendiente; se ejecuta desde el navegador (con clave de mantenimiento) o desde la terminal, y revisa los requisitos del servidor.
- **Activación de cuentas por correo**: los usuarios nuevos (desde Empleados o Usuarios) reciben un enlace para crear su propia contraseña, válido 7 días. Ya no se usa el número de identidad como contraseña inicial; los usuarios existentes no cambian. En Usuarios se ve quién está **Sin activar** y se le puede reenviar la invitación.
- **Bloqueo por IP**: 5 inicios de sesión fallidos en 15 minutos desde una misma conexión la bloquean 15 minutos. El inicio de sesión tiene además token CSRF.
- **Respaldo semanal del super administrador**: al iniciar sesión se descarga un respaldo completo (base central, base de cada empresa y archivos subidos), uno cada 7 días. Un respaldo incompleto se entrega con aviso, pero no cuenta como el de la semana. La lógica de respaldo se comparte con el cron (`config/respaldo.php`).
- **Orden de pago automática atómica**: si al autorizar no se puede generar la orden de pago, la autorización se revierte y el usuario ve el error. Antes quedaba autorizada sin OP. Las notificaciones de "autorizado" salen solo cuando la acción quedó completa.
- **Índices** por estado y fecha en las tablas de procesos. El dashboard y los reportes filtran por rangos de fechas para usarlos (mismas cifras).
- **Avisos emergentes como texto** (no HTML) y **política de seguridad de contenido (CSP)**: todo se carga desde el propio sistema.
- **Código JavaScript normalizado** en 20 módulos: bloques sin escapes, con los valores de PHP insertados por nombre. El JS resultante es idéntico.
- Eliminadas las tablas sin uso `cuentas_bancarias` y `movimientos_bancarios`, y `composer.phar`.
- **`REQUISITOS.md`**: requisitos del servidor, configuración, instalación, despliegue y trabajos de cron.
- Corregido: fechas en inglés en el dashboard ("27 de October") y en Mi Perfil.

## 1.7.0 — 2026-10-27
**Adjuntar documentos al llenar el formulario**
- Los formularios de los procesos tienen al final la sección **Documentos adjuntos**: liquidaciones / reembolsos, anticipos, solicitud de compra, cotizaciones, orden de compra, orden de pago, nota de recepción, caja chica, vacaciones, permisos, préstamos y liquidaciones laborales.
- Las facturas, cotizaciones o fotos se eligen mientras se llena el formulario (también con la cámara del celular o arrastrándolas). Se ven en una lista donde se pueden quitar y se suben solas al guardar. Ya no hace falta guardar primero y adjuntar después.
- Se suben una por una con las mismas validaciones del panel de adjuntos (tipo de archivo, tamaño máximo, permisos). Las fotos grandes se reducen antes de subirlas. Si algún archivo no se puede adjuntar, el proceso queda guardado igual y el aviso dice cuál faltó, para agregarlo desde el panel.
- En los formularios que se abren en una ventana (vacaciones, permisos, préstamos, liquidaciones), al cancelar se descartan los archivos elegidos.

## 1.6.0 — 2026-10-27
**Página principal y manual de uso**
- **Página principal** (`index.php`, la portada del dominio). Presenta el sistema a quien quiera contratarlo, con el mismo diseño del panel, en modo claro y oscuro y adaptada al celular. Incluye:
  - módulos, flujo de aprobación, ventajas y seguridad;
  - formulario **"Solicitar información"**, que llega por correo y al responderlo la respuesta va directo al interesado;
  - acceso visible para los clientes: **"Iniciar sesión"** en la barra superior, en la portada, en una sección propia y, en celulares, un botón fijo.
  - No depende de la base de datos: sigue en pie aunque la base no responda.
- El **inicio de sesión** pasa a `login.php`. Los enlaces de los correos enviados antes de este cambio (`index.php?ir=…`) siguen funcionando.
- El login tiene un enlace **"Conocer Proscala"** que lleva a la página principal.
- **Manual de uso** (`README.md`) para los usuarios de las organizaciones: ingreso, pantalla, aprobaciones, notificaciones, adjuntos, documentos, guía de cada módulo, administración de la cuenta y preguntas frecuentes.
- Configuración (`proscala_config.php`): nueva sección `ventas` con el correo que recibe el formulario y el teléfono y WhatsApp que se muestran en la página (ver `config/credenciales.ejemplo.php`). Sin ella, el formulario se envía al remitente del correo del sistema.
- `config/base.php`: la parte de la configuración que no usa la base de datos (credenciales, errores) se separó de `config/db.php`.

## 1.5.1 — 2026-10-27
**Correcciones de diseño**
- **Pie de página en celulares**: ya no queda corrido fuera de la pantalla. Ocupa todo el ancho, centrado.
- **Barra superior en celulares**: el nombre de la empresa queda centrado entre el logo y los botones.
- **Foto de perfil**: corregido el error al cambiarla. La carpeta de fotos se crea si no existe. Si el servidor no tiene la extensión GD, la foto se guarda sin recortar (antes fallaba sin mensaje). Se acepta hasta 5 MB, como indica el servidor, y la foto de la barra superior se actualiza al momento.
- **Colores de las alertas según el tema**: en modo oscuro las alertas conservan su color (aviso, información, histórico…) en tonos oscuros; antes todas quedaban grises. Bootstrap ahora sigue el tema del sistema (`data-bs-theme`), así que también se adaptan las filas de color de las tablas (por ejemplo "Solo sus propias solicitudes" en Roles). Los avisos emergentes de error de Mi Perfil ahora sí se muestran en rojo.
- **Pestañas en modo oscuro** (Catálogos y demás): la pestaña activa se ve con los colores del tema.
- **Tablas vacías**: ya no aparece el aviso de error de DataTables cuando una lista no tiene registros. Se muestra el mensaje "No hay…" de la propia lista.

## 1.5.0 — 2026-10-27
**Impresión: una plantilla por documento**
- `print.php` ya no es un archivo de más de 3,500 líneas: ahora solo valida el pedido y entrega el documento con su plantilla en `templates/print/`, una por documento (solicitud de compra, orden de compra, orden de pago, planillas, recibos, anticipos, liquidaciones, vacaciones, permisos, constancias, caja chica, memorandos, actas…).
- Todas las plantillas comparten las mismas partes comunes, así que el diseño es igual en todos los procesos y un cambio de estilo se hace en un solo lugar:
  - `_inicio.php`: estilos y barra Cerrar / Descargar PDF.
  - `_org.php`: encabezado de la organización (antes estaba copiado 10 veces).
  - `_pagina_inicio.php` / `_pagina_fin.php`: página común.
  - `_fin.php`: descarga en PDF.
  - `_funciones.php`: firmas.
- Los documentos se ven exactamente igual que antes. Se comprobó comparando el HTML de los 26 tipos de documento (33 casos, incluidos recibos individuales, liquidación con voucher de alimentación y proceso de compra completo), antes y después del cambio.
- `print.php` y `pdf_download.php` validan los tipos de documento con la misma lista del sistema.
- La carpeta `templates` no se puede abrir desde la web, igual que las demás carpetas internas.

## 1.4.0 — 2026-10-27
**Notificaciones**
- Campana en la barra superior con un consolidado de lo importante para cada usuario:
  - **Por aprobar**: los procesos que puede revisar o autorizar en este momento (con las mismas reglas del flujo y del organigrama).
  - **Avisos**: sus procesos revisados, autorizados, rechazados (con el motivo) o corregidos, y los que esperan su revisión o autorización.
  - Muestra cuántos hay pendientes y sin leer, se actualiza sola cada 2 minutos y tras cada acción, y anuncia los avisos nuevos. Al abrir un proceso, sus avisos quedan leídos; también se puede marcar todo como leído.
- Correo con cada aviso, con un botón que abre el proceso (si no hay sesión abierta, al entrar se va directo a él).
- A quién se avisa:
  - Un proceso nuevo, corregido o una orden de pago generada al autorizar: al puesto superior más cercano que aprueba procesos, según el organigrama de quien lo creó. Si ese puesto no tiene usuarios, a los Administradores.
  - Un proceso revisado: a quien lo creó, y a quien le toca autorizarlo (nunca a quien lo revisó).
  - Un proceso autorizado, rechazado o corregido: a quien lo creó y al empleado a cuyo nombre está.
- En Mi Perfil cada usuario puede dejar de recibir los avisos por correo; en la campana siempre aparecen.
- La consulta automática de la campana no cuenta como actividad: la sesión se sigue cerrando tras 2 h sin uso.
- Al abrir cualquier página con la sesión vencida, después de iniciar sesión se vuelve a esa página.
- Base de datos: tabla `notificaciones` y columna `usuarios.notificar_correo`.

## 1.3.0 — 2026-10-27
**Historial de rechazos con evidencia**
- Cada rechazo queda guardado con quién lo hizo, cuándo y el motivo, en el historial del proceso. Ya no se pierde cuando el proceso se corrige y vuelve a revisión: el panel del flujo muestra el rechazo vigente y los anteriores ("Corregido después").
- Al rechazar se puede adjuntar evidencia: fotos (también con la cámara del celular), PDF u otros documentos. Se muestra junto a su rechazo, la ve quien hizo la solicitud y no se puede quitar (es constancia). Si un archivo de evidencia no es válido, el rechazo no se aplica.
- La bitácora registra cada rechazo con su motivo y la evidencia adjunta.
- Base de datos: tabla `rechazos` y columna `adjuntos.rechazo_id`; los rechazos anteriores pasaron al historial.

## 1.2.0 — 2026-10-27
**Diálogos con el diseño del sistema**
- Las confirmaciones y avisos ya no usan las ventanas del navegador: se muestran en un diálogo propio de Proscala (ícono, título, mensaje y botones con el estilo del sistema, en modo claro y oscuro).
- Las acciones que borran o reemplazan datos se distinguen con botón rojo y un texto claro ("Eliminar", "Quitar", "Reemplazar"…).
- Aplicado en todos los módulos: eliminar registros y catálogos, quitar adjuntos, logo o foto, liquidar caja chica, aprobar actas, emitir memorandos, cancelar préstamos, distribuciones de planillas, crear usuarios de empleados, puestos, desbloquear usuarios, revisar y autorizar procesos.

## 1.1.0 — 2026-10-27
**Librerías locales**
- Todas las librerías se sirven desde el propio sistema (`assets/vendor/`), sin CDN: Bootstrap 5.3.2, jQuery 3.7.1, DataTables 1.13.7 (+ Responsive 2.5.0 y su idioma español), Flatpickr 4.6.13 (antes se cargaba "la última versión" sin fijar), Select2 4.1.0-rc.0 (+ tema Bootstrap 5), Chart.js 4.4.1, Font Awesome 6.5.0, html2pdf y la fuente Inter (antes de Google Fonts).
- El sistema funciona aunque un CDN falle o esté bloqueado, y ya no depende de servicios externos para dibujarse.
- Los archivos estáticos llevan marca de versión: el navegador toma la versión nueva automáticamente.

## 1.0.1 — 2026-10-27
**Limpieza**
- Eliminados archivos que ya no se usaban: el instalador `setup.php`, `pdf_vouchers.php` (roto y sin enlaces), `jszip.min.js`, imágenes viejas (`Imagen1.png`, `logo2.png`, `logo2aa.png`), los esquemas de la versión de una sola empresa (`schema.sql`, `seed_data.sql`, `fix_cuentas.sql`), el corte histórico ya aplicado y todas las migraciones (la base de producción se reemplaza completa). Siguen disponibles en el historial de Git.
- `database/proscala_master.sql` queda como estructura vacía de la base central.
- Corregidos los textos con caracteres dañados en Activos Fijos ("CÃ³digo" → "Código", etc.). Revisados el resto del código y los datos: no hay más casos.

## 1.0.0 — 2026-10-27
Primera versión con control de versiones. Reúne todo lo construido hasta la fecha:

- **Multiempresa**: una base de datos por empresa; inicio de sesión por RTN (recordado en el navegador); el mismo correo puede pertenecer a varias empresas; super administrador que gestiona las empresas; logo propio por empresa en los documentos.
- **Puestos y permisos**: puestos configurables por empresa con jerarquía (organigrama), módulos por puesto, "solo sus propias solicitudes" y "aprueba procesos".
- **Usuarios de empleados**: cada empleado con correo es usuario (contraseña inicial = número de identidad, cambio obligatorio al entrar).
- **Flujo Creado → Revisado → Autorizado** en solicitudes, órdenes de compra y órdenes de pago, con las mismas firmas en los documentos; rechazo con motivo obligatorio.
- **Correlativo compartido**: cada proceso termina en una orden de pago con su mismo número (desde el #200; reinicia cada año); la OP se genera al autorizar.
- **Corte histórico**: procesos anteriores marcados como históricos (consulta e impresión, sin edición).
- **Edición por rangos superiores**: nunca por quien creó el proceso; editar un proceso autorizado lo devuelve a revisión y actualiza su OP.
- **Documentos adjuntos** en todos los procesos (archivos o foto con la cámara del celular).
- **Catálogos** unificados (catálogo contable, cargos, departamentos, bancos).
- **Bitácora de actividad** de todo lo que hace cada usuario.
- **Navegación sin recargar** la página.
- **Seguridad**: credenciales fuera del código (`proscala_config.php`), carpetas internas bloqueadas, HTTPS obligatorio, cookies seguras, sesión que se extiende con la actividad y se cierra tras 2 h inactiva, bloqueo tras 5 contraseñas incorrectas (lo desbloquea un administrador), restablecer contraseña por correo, página de error amable.
- **Respaldos automáticos** por cron (`cron/backup.php`).
