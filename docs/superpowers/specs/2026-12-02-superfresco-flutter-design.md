# Diseño — App móvil Flutter de SuperFresco

Fecha: 2026-12-02

## Intención

Tener una app Android (APK) de SuperFresco con la misma identidad visual que la web
(`https://inventario-laravel.wasmer.app`) y conectada a la API REST ya existente
(`/api`, Laravel Sanctum). La app y la web comparten el mismo backend y la misma base de
datos, así que lo que se haga en una se ve en la otra (una venta hecha en la app aparece
en la web, un producto creado en la web aparece en la app).

## Metas

- Una sola app para los tres roles: **cliente**, **empleado** y **administrador**.
  Tras el login, el menú y las pantallas cambian según `user.rol`, igual que el sidebar web.
- Consumir solo la API existente en `routes/api.php`; el backend no se modifica.
- Sesión persistente (el token se guarda en el dispositivo).
- APK de release compilable con `flutter build apk`.

## No-metas

- No se cambia el backend Laravel ni la base de datos.
- No hay modo offline ni sincronización local.
- No se hace versión iOS ni web (el código Flutter lo permitiría, pero no se prueba).
- No hay notificaciones push ni tiempo real por sockets (el "stock en vivo" se refresca
  con un botón y con pull-to-refresh).

## Anti-metas (sería un fracaso aunque funcione)

- Que se vea como una app genérica de Material azul y no como SuperFresco.
- Que un cliente pueda ver o entrar a pantallas de administrador.
- Que los errores de la API (422 con validaciones, 401, 403) se traguen sin mensaje.

## Restricciones

- URL base configurable en un solo archivo (`lib/config/api_config.dart`), por defecto
  `https://inventario-laravel.wasmer.app/api`.
- Formato de respuesta de la API: `{success, message, data}` y en errores `{success:false, message, errors}`.
- Los precios llegan como string (`"25000.00"`) y se formatean en pesos colombianos.
- Algunas listas vienen paginadas (Laravel paginator: `data.data`, `current_page`, `last_page`).
- Flutter instalado en `C:\src\flutter`.

## Enfoques considerados

| Enfoque | Ventaja | Desventaja |
|---|---|---|
| **A. Provider + http** (elegido) | Simple, muy documentado, fácil de explicar y mantener; coherente con el estilo didáctico del proyecto Laravel | Algo más de código manual para cargar y refrescar datos |
| B. Riverpod + dio | Caché y estados de carga automáticos, subida de archivos cómoda | Curva de aprendizaje mayor, más "magia" |
| C. GetX | Muy rápido de escribir | Mezcla rutas, estado y dependencias; desaconsejado hoy |

El usuario eligió **A**.

## Diseño

### Ubicación y paquetes

- Proyecto nuevo en `C:\laragon\www\superfresco_app` (nombre de paquete `superfresco_app`,
  id Android `com.superfresco.app`).
- Paquetes: `provider`, `http`, `shared_preferences`, `google_fonts`, `intl`,
  `image_picker` (foto de producto), `url_launcher` (abrir facturas y reportes en PDF),
  `fl_chart` (gráficas del dashboard y los reportes).

### Estructura

```
lib/
  config/api_config.dart        URL base
  core/api_client.dart          GET/POST/PUT/PATCH/DELETE, token Bearer, parseo y ApiException
  core/theme.dart               colores y tipografía de SuperFresco
  core/format.dart              moneda COP, fechas
  models/                       Usuario, Producto, Categoria, Proveedor, Cliente, Venta, DetalleVenta, Movimiento
  services/                     un servicio por recurso (auth, productos, categorias, ventas, inventario, clientes, proveedores, usuarios, reportes, dashboard)
  providers/auth_provider.dart  sesión, token, rol
  providers/cart_provider.dart  carrito (cliente) y venta en caja (empleado/admin)
  widgets/                      tarjetas, chips de estado, estados vacío/error/carga, drawer por rol
  screens/                      una carpeta por módulo
```

### Identidad visual (tomada de la web)

- Verde principal `#106F4E`, fondo `#F8FAFC`, tarjetas blancas con borde `#E2E8F0` y esquinas redondeadas.
- Texto `#0F172A` / secundario `#64748B`; acentos dorado `#D97706` (ofertas, alertas de stock bajo)
  y coral `#F43F5E` (agotado, eliminar).
- Tipografías: **Outfit** (títulos) y **Plus Jakarta Sans** (texto).
- Login partido como en la web: en el móvil, una cabecera verde con degradado y logo, y debajo
  el formulario en una tarjeta blanca.

### Pantallas por rol

**Públicas:** splash (revisa el token guardado), login, registro (crea un cliente).

**Cliente:**
- Inicio/Tienda: banner, chips de categoría, buscador y cuadrícula de productos (`GET /productos`, `/categorias`).
- Detalle de producto y botón "agregar al carrito".
- Carrito → checkout con método de pago (`POST /ventas`).
- Mis pedidos (`GET /ventas`), detalle y factura (`GET /ventas/{id}/factura`, PDF en el navegador).
- Perfil: editar datos y contraseña (`PUT /auth/profile`), cerrar sesión.

**Empleado** (todo lo del cliente para consultar el catálogo, más):
- Dashboard (`GET /dashboard`).
- Productos: lista, crear, editar con foto o URL, activar/desactivar y eliminar.
- Inventario: stock en vivo con niveles (`/inventario/stock-live`), movimientos de entrada, salida y ajuste (`POST /inventario/{id}/mover`), historial.
- Ventas / caja: nueva venta eligiendo cliente y productos, lista y factura.
- Clientes: lista, crear y editar.

**Administrador** (todo lo del empleado, más):
- Categorías (CRUD), proveedores (CRUD y activar), usuarios (CRUD, cambiar rol, activar).
- Eliminar ventas.
- Reportes anuales con gráfica mensual y exportación a PDF.

La navegación usa un `Drawer` con las secciones del rol (como el sidebar web). Para el
cliente hay una barra inferior: Tienda, Carrito, Pedidos y Perfil.

### Manejo de errores

`ApiClient` lanza `ApiException(message, errors, statusCode)`. Las pantallas muestran
`message` en un SnackBar y los `errors` de validación en los campos del formulario. Un 401
cierra la sesión y lleva al login.

### PDFs

Las facturas y los reportes en PDF necesitan el token. La app descarga el PDF con el header
Bearer, lo guarda en un archivo temporal y lo abre con el visor del sistema
(se añaden `path_provider` y `open_filex`).

## Decisiones del constructor (marcadas como mías)

- Nombre y ruta del proyecto, id Android, lista de paquetes.
- Barra inferior para el cliente y drawer para el personal.
- La venta en caja usa `POST /ventas` con `id_cliente` opcional y `estado: completada`;
  el pedido del cliente no envía `estado` (lo decide el backend).
- Permiso de Internet en `AndroidManifest.xml`.

## Pendiente para el constructor

- Ajustar los modelos a los campos reales de cada respuesta (validar contra la API en producción).
- Verificar con `flutter analyze` y `flutter build apk --release`.
