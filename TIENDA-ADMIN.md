# Tienda + panel de administración

| Qué | Dónde |
|---|---|
| Tienda pública | `https://onlycomp.com.ar/tienda/` |
| Detalle de producto | `https://onlycomp.com.ar/tienda/producto.php?p=nombre-del-producto` |
| Panel admin | `https://onlycomp.com.ar/admin/` |

Desde el panel se pueden **crear, editar, publicar/despublicar, duplicar y eliminar** productos, cada uno con
**hasta 10 fotos** (la primera es la portada; se reordenan con ★ ← →) y una **ficha técnica** (una línea
`Etiqueta: valor` por dato, por ejemplo `Procesador: Intel Core i5 4.ª gen.`), que se muestra igual que las
fichas del inicio.

La sección **Equipos disponibles** del inicio muestra sola hasta 4 productos publicados de la tienda
(primero los marcados como **Destacado**). Mientras la tienda no tenga productos publicados, el inicio
sigue mostrando las 4 tarjetas fijas que tiene en `index.html`.

Sin Mercado Pago ni transferencia configurados, la tienda funciona igual con el botón **Comprar por WhatsApp**.

---

## 1. Requisitos del hosting (en Hostinger: hPanel → Avanzado → Configuración de PHP)

- **PHP 8.0 o superior** (recomendado 8.2/8.3).
- Extensiones activadas: **pdo_sqlite**, **gd**, **mbstring**, **exif** y **curl** (normalmente vienen activas).
- Límites de subida:
  - `upload_max_filesize` → **10M** o más
  - `post_max_size` → **64M** o más (es el total de un guardado con varias fotos)
  - `max_file_uploads` → **20**

## 2. Crear el usuario administrador

En el servidor, al lado de `index.html`, creá un archivo **`.env`** copiando `.env.example` y completá:

```env
ADMIN_USER=tu-usuario
ADMIN_PASSWORD=una-contraseña-larga-y-única
WA_NUMBER=5491176334473
```

- El `.env` está bloqueado por `.htaccess` y **nunca se sube a GitHub** (está en `.gitignore`).
- **Ese usuario y contraseña son solo el acceso inicial.** Después de ingresar, en **Mi cuenta** elegí tu propio
  usuario y contraseña (mínimo 10 caracteres). Se guardan cifrados en la base y desde ese momento los del `.env`
  dejan de funcionar. Al cambiar la contraseña se cierran las sesiones abiertas en otros dispositivos.
- **Si te olvidás la contraseña:** agregá `ADMIN_RESET=1` al `.env` del servidor, ingresá con el usuario y la
  contraseña del `.env`, elegí una contraseña nueva en **Mi cuenta** y después borrá la línea `ADMIN_RESET=1`.
- Tras 5 intentos fallidos de ingreso, esa conexión queda bloqueada 15 minutos.
- La sesión se cierra sola tras 2 horas sin actividad.

## 3. Mercado Pago

Sin configurar, la tienda funciona igual pero solo con **Comprar por WhatsApp**. Con Mercado Pago, cada producto
muestra **Comprar con Mercado Pago**: el cliente deja nombre, celular, email (opcional) y forma de entrega, y paga en
Mercado Pago con tarjeta de crédito, débito, dinero en cuenta o efectivo. El dinero va directo a la cuenta del negocio;
el sitio nunca ve ni guarda datos de tarjetas.

**Requisito del sitio:** HTTPS. `onlycomp.com.ar` ya lo tiene y redirige `http` → `https`.

### 3.1 Crear la aplicación

1. Con la cuenta de Mercado Pago **del negocio**, entrá a **https://www.mercadopago.com.ar/developers/panel/app**
   y tocá **Crear aplicación** → *Pagos online* → **Checkout Pro**.
2. En **Credenciales de producción** completá los datos del negocio y la URL del sitio (`https://onlycomp.com.ar`)
   para activarlas.

### 3.2 Probar sin plata real

1. En la aplicación → **Cuentas de prueba**, creá dos: una **vendedora** y una **compradora**.
2. Ingresá a Mercado Pago con la cuenta **vendedora de prueba**, creá ahí una aplicación y copiá su
   *Access Token* de producción al `.env` del servidor:
   ```env
   MP_ACCESS_TOKEN=APP_USR-xxxxxxxx
   MP_TEST=1
   ```
   (`MP_TEST=1` hace que la tienda muestre el aviso "Modo de prueba". Si tu token de prueba empieza con `TEST-`, no hace falta.)
3. En el panel → **Ventas** → **Probar conexión**: tiene que decir "Conectado a la cuenta … · cuenta de prueba".
4. Comprá un producto desde la tienda **en una ventana de incógnito**, iniciando sesión en Mercado Pago con la cuenta
   **compradora de prueba** y una de las tarjetas de prueba de Mercado Pago. Al aprobarse, la venta pasa a **Pagado**,
   se descuenta el stock y te llega el email de aviso.

### 3.3 Pasar a producción

1. Reemplazá en el `.env` el token por el *Access Token* de **Credenciales de producción** de la cuenta real del negocio
   y **borrá `MP_TEST=1`**.
2. En **Ventas** → **Probar conexión**: tiene que decir "producción: los pagos son reales".
3. Recomendado: en la aplicación → **Webhooks**, configurá la URL `https://onlycomp.com.ar/tienda/mp-webhook.php`,
   evento **Pagos**, y copiá la *clave secreta* al `.env`:
   ```env
   MP_WEBHOOK_SECRET=xxxxxxxx
   ```
   Sin la clave igual funciona: el sitio siempre confirma cada pago consultándolo a Mercado Pago.

En **Ventas** hay un recuadro con el estado: token cargado (prueba o producción), clave del webhook y HTTPS.

### Cómo funciona una venta

1. El cliente toca **Comprar con Mercado Pago** y deja sus datos.
2. Paga en la página de Mercado Pago.
3. Al acreditarse, la venta pasa a **Pagado**, el **stock se descuenta solo** y llegan dos emails: uno al negocio
   (con el WhatsApp del comprador y la forma de entrega) y otro al comprador, si dejó su email.
   Si devolvés el dinero desde Mercado Pago, la venta pasa a **Devuelto** y el stock vuelve.
4. En **Ventas** ves qué hay que entregar. Cuando entregás, tocás **✓ Marcar entregado**.

Si una venta queda en "Esperando pago" y sabés que se pagó, tocá **↻ Actualizar** y se consulta el estado en Mercado Pago.

### 3.4 Transferencia bancaria

Para ofrecerla en el checkout (junto a Mercado Pago, o sola), completá en el `.env` los datos de la cuenta.
Alcanza con el alias o el CBU/CVU; el resto es opcional:

```env
TRANSFER_ALIAS=mi.alias.mp
TRANSFER_CBU=0000000000000000000000
TRANSFER_HOLDER=Nombre del titular
TRANSFER_CUIT=20-12345678-9
TRANSFER_BANK=Banco o billetera
```

1. El cliente elige **Transferencia bancaria** y ve los datos de la cuenta, con botones para copiar alias y CBU.
   Si dejó su email, también se los mandamos por email. Envío gratis, como dice el sitio.
2. La venta aparece en **Ventas → Sin pagar** como "Esperando pago · Transferencia" y te llega un email de aviso.
   **El stock no se reserva**: hasta que confirmás, otro cliente puede comprar la misma unidad.
3. Cuando ves la plata acreditada en la cuenta, tocá **✓ Recibí la transferencia**: pasa a **Pagado**, se descuenta
   el stock y le llega al cliente el email de confirmación. Si no paga, tocá **Cancelar**.

Las ventas por WhatsApp, transferencia o en el local se cargan a mano en **Ventas → Registrar una venta**:
así el **Resumen** incluye todo lo que se vende.

## 4. Subir los archivos

Las carpetas y archivos nuevos son:

```
admin/        → panel (ingreso, publicaciones, ventas, resumen, importador)
tienda/       → tienda pública, checkout, botón de arrepentimiento y garantía
includes/     → código interno (bloqueado al navegador)
data/         → base de datos (bloqueada al navegador; se crea sola)
uploads/      → fotos de productos (no ejecuta código)
assets/css/tienda.css, assets/js/tienda.js
.env.example  → modelo para crear el .env del servidor
```

La base de datos (`data/tienda.sqlite`) se crea sola la primera vez que se entra a la tienda o al panel.

## 5. ⚠️ Copias de seguridad

Los productos, las ventas y las fotos **solo existen en el servidor**, no en GitHub. Respaldá cada tanto:

- `data/tienda.sqlite` → productos, ventas y pedidos de arrepentimiento
- `uploads/productos/` → todas las fotos

## 6. Cargar muchos productos de una vez (desde Excel)

En **Publicaciones → Importar desde Excel**: copiá las filas de la planilla y pegalas. Columnas, en este orden:

`Cantidad | Producto | Categoría | Precio | Procesador | Memoria | Disco`

Procesador, memoria y disco son opcionales y arman la ficha técnica. Se crean como **borradores**:
después a cada uno le agregás fotos, revisás el precio y lo publicás.

## 7. Botón de arrepentimiento (obligatorio por ley)

El pie de la tienda y del inicio tiene el link a `/tienda/arrepentimiento.php` (Res. 424/2020). Cuando alguien lo usa,
recibe un código de seguimiento, llega un email al mismo destino que el formulario de contacto
(o al de `STORE_EMAIL` en el `.env`) y aparece **Arrepentimientos** en el menú del panel.
Hay que contactarlo dentro de las 24 h hábiles, coordinar la devolución (el envío lo paga el negocio) y devolverle el dinero.

**Revisá con el cliente el texto de `/tienda/garantia.php`**: el plazo de 3 meses es el que figura en el sitio,
pero las condiciones de cobertura (qué cubre y qué no) son un texto base.

## 8. Probar en tu computadora

Hace falta PHP (`winget install PHP.PHP.8.3`) y un `.env` local con `ADMIN_USER` y `ADMIN_PASSWORD`.
Doble clic en **`iniciar-tienda-local.bat`**, o desde la carpeta del sitio:

```bash
php -S localhost:8000
```

Y abrí `http://localhost:8000/admin/`. En la compu los emails no salen (no hay servidor de correo) y Mercado Pago
no puede avisarle al sitio: en **Ventas** usá **↻ Actualizar** para consultar el estado de un pago.

---

## Cómo está hecho (para quien lo mantenga)

Es la misma base que la tienda de Miventech, adaptada a Only Comp.

- **Base de datos:** SQLite (`data/tienda.sqlite`): `products`, `product_images`, `orders` y `withdrawals`.
  Se crean y actualizan solas en `includes/bootstrap.php`.
- **Ficha técnica:** columna `specs` (texto). `spec_rows()` la convierte en filas para la tarjeta y la página del producto.
- **Inicio:** `tienda/destacados.php` devuelve hasta 4 productos en JSON; `assets/js/site.js` (`initHomeProducts`)
  reemplaza las tarjetas fijas del `index.html`.
- **Imágenes:** `includes/images.php` valida que sean JPG/PNG/WEBP reales, corrige la rotación de fotos de celular,
  las redimensiona (1600 px + miniatura de 600 px) y las convierte a WEBP. Los nombres son aleatorios.
- **Emails:** `includes/mailer.php` usa `mail()` de PHP, igual que el formulario de contacto.
- **Seguridad:** token CSRF en todos los formularios, sesión `httponly`/`SameSite=Lax`, consultas preparadas,
  todo el texto escapado al mostrarse, `uploads/` sin ejecución de scripts, `includes/` y `data/` bloqueadas.
- **Precios:** en pesos, enteros (sin centavos). El "precio anterior" se muestra tachado con el % de descuento.
- **Borradores:** no aparecen en la tienda, pero con la sesión de admin abierta se pueden previsualizar.
