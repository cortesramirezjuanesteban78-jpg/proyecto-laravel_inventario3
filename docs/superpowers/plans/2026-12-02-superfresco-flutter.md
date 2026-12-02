# App Flutter SuperFresco — Plan de implementación

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** App Android Flutter para los tres roles de SuperFresco, con la identidad visual de la web, que consume la API Laravel existente.

**Architecture:** `ApiClient` (http + token Bearer) → servicios por recurso → `ChangeNotifier` providers (auth, carrito) → pantallas por módulo. El rol del usuario autenticado decide la navegación (barra inferior para el cliente, drawer para el personal).

**Tech Stack:** Flutter (Dart 3), provider, http, shared_preferences, google_fonts, intl, image_picker, url_launcher, fl_chart, path_provider, open_filex.

**Spec:** `docs/superpowers/specs/2026-12-02-superfresco-flutter-design.md`

## Global Constraints

- Proyecto en `C:\laragon\www\superfresco_app`, paquete `superfresco_app`, applicationId `com.superfresco.app`, nombre visible "SuperFresco".
- URL base única en `lib/config/api_config.dart`: `https://inventario-laravel.wasmer.app/api`.
- Colores: primario `#106F4E`, fondo `#F8FAFC`, tarjeta `#FFFFFF`, borde `#E2E8F0`, texto `#0F172A`, secundario `#64748B`, dorado `#D97706`, coral `#F43F5E`. Fuentes: Outfit (títulos) y Plus Jakarta Sans (texto).
- Toda la UI está en español. Moneda en COP sin decimales (`$ 25.000`).
- El backend Laravel no se modifica.
- Respuesta API: `{success, message, data}`; error: `{success:false, message, errors}`.

## Review Focus

1. Precios y números que llegan como string (`"25000.00"`), como int o como null → se parsean sin excepción.
2. Listas paginadas (`data.data`) y no paginadas (`data` como lista) en el mismo endpoint → ambas producen una lista.
3. 401 en cualquier llamada (token revocado) → se cierra la sesión y se vuelve al login.
4. 422 con `errors` → el primer mensaje de cada campo se muestra en el formulario y el SnackBar muestra `message`.
5. Sin conexión o timeout → mensaje "No se pudo conectar con el servidor" y opción de reintentar, sin pantalla roja.

---

### Task 1: Scaffold, tema y configuración

**Files:**
- Create: proyecto con `flutter create --org com.superfresco --project-name superfresco_app superfresco_app`
- Create: `lib/config/api_config.dart`, `lib/core/theme.dart`, `lib/core/format.dart`
- Modify: `android/app/src/main/AndroidManifest.xml` (permiso INTERNET, label "SuperFresco"), `pubspec.yaml`
- Test: `test/format_test.dart`

**Interfaces:**
- Produces: `ApiConfig.baseUrl`; `AppColors.{primary,bg,card,border,text,muted,gold,coral}`; `buildAppTheme() -> ThemeData`; `money(num v) -> String`; `toNum(dynamic v) -> double`; `toInt(dynamic v) -> int`; `fecha(String? iso) -> String`.

- [ ] Test: `money(25000) == '\$ 25.000'`; `toNum('25000.00') == 25000`; `toNum(null) == 0`; `toInt('7') == 7`.
- [ ] Ejecutar `flutter test test/format_test.dart` → FAIL.
- [ ] Implementar (intl `NumberFormat('#,##0','es_CO')`).
- [ ] `flutter test` → PASS.
- [ ] Commit.

### Task 2: ApiClient y modelos

**Files:**
- Create: `lib/core/api_client.dart`, `lib/core/api_exception.dart`, `lib/models/*.dart`
- Test: `test/api_client_test.dart`, `test/models_test.dart`

**Interfaces:**
- Produces: `class ApiException {String message; Map<String,List<String>> errors; int status; String? fieldError(String f);}`; `class ApiClient {ApiClient({http.Client? client}); String? token; void Function()? onUnauthorized; Future<dynamic> get(String path,{Map<String,String>? query}); post(path, body); put(path, body); patch(path,[body]); delete(path); Future<dynamic> multipart(String path, Map<String,String> fields, {String? fileField, String? filePath}); Future<List<int>> bytes(String path);}` — devuelve `json['data']`.
- `List<Map<String,dynamic>> listOf(dynamic data)` (acepta lista o paginador).
- Modelos con `fromJson`: `Usuario(id, nombres, apellidos, email, telefono, rol, estado)`, `Categoria(id, nombre, descripcion, productosCount)`, `Proveedor`, `Cliente`, `Producto(id, codigo, nombre, descripcion, precio, stockActual, stockMinimo, imagenUrl, estado, idCategoria, idProveedor, categoriaNombre)`, `Venta(id, fecha, metodoPago, estado, total, clienteNombre, detalles)`, `DetalleVenta`, `Movimiento`.

- [ ] Tests con `MockClient`: éxito devuelve `data`; 422 lanza `ApiException` con `fieldError('email')`; 401 invoca `onUnauthorized`; `SocketException` → mensaje "No se pudo conectar con el servidor"; header `Authorization: Bearer t` presente cuando `token='t'`; `listOf` con lista y con paginador.
- [ ] Test de modelos con el JSON real de producto (precio string, categoría anidada, proveedor null).
- [ ] FAIL → implementar → PASS → commit.

### Task 3: Servicios por recurso

**Files:**
- Create: `lib/services/{auth,producto,categoria,venta,inventario,cliente,proveedor,usuario,reporte,dashboard}_service.dart`

**Interfaces:**
- Cada servicio recibe `ApiClient` en el constructor y expone los endpoints de `routes/api.php` con modelos tipados, p. ej. `ProductoService.listar({String? q, int? categoria}) -> Future<List<Producto>>`, `crear(Map<String,String> f, {String? imagen})`, `actualizar(int id, …)` (multipart POST `/productos/{id}`), `toggle(int id)`, `eliminar(int id)`; `VentaService.crear({required List<Map> items, required String metodoPago, int? idCliente, String? estado})`; `InventarioService.stockLive({String? q})`, `mover(int id, String tipo, int cantidad, String? obs)`, `movimientos()`; `ReporteService.anual(int year) -> Map`, `pdfBytes(int year)`; `DashboardService.obtener() -> Map<String,dynamic>`.
- `AuthService.login(email, password) -> ({Usuario user, String token})`, `register(...)`, `me()`, `updateProfile(...)`, `logout()`.

- [ ] Test `test/services_test.dart`: `VentaService.crear` envía `{"items":[{"id_producto":7,"cantidad":2}],"metodo_pago":"efectivo"}`; `ProductoService.listar` parsea el paginador.
- [ ] FAIL → implementar → PASS → commit.

### Task 4: Providers de sesión y carrito

**Files:**
- Create: `lib/providers/auth_provider.dart`, `lib/providers/cart_provider.dart`
- Test: `test/providers_test.dart`

**Interfaces:**
- `AuthProvider extends ChangeNotifier {Usuario? user; bool loading; bool get isAdmin; bool get isStaff; Future<void> restore(); login(); register(); logout();}` — guarda el token en `shared_preferences` con la clave `auth_token`.
- `CartProvider extends ChangeNotifier {add(Producto p,[int q=1]); setQty(int id,int q); remove(int id); clear(); int get count; double get total; List<Map<String,int>> toItems();}` — no supera `stockActual`.

- [ ] Tests: el carrito suma el total y limita la cantidad al stock; `isStaff` es true para administrador y empleado; `logout` borra el token.
- [ ] FAIL → implementar → PASS → commit.

### Task 5: Auth UI y shell por rol

**Files:**
- Create: `lib/main.dart`, `lib/app.dart`, `lib/screens/auth/{splash,login,register}_screen.dart`, `lib/screens/shell/{client_shell,staff_shell}.dart`, `lib/widgets/{async_view,empty_state,status_chip,app_drawer,product_card}.dart`

**Interfaces:**
- `AsyncView<T>(future, builder)` con estados de carga, error (botón Reintentar) y vacío.
- `StaffShell` con drawer: Dashboard, Productos, Inventario, Ventas, Clientes y, solo para admin, Categorías, Proveedores, Usuarios y Reportes.

- [ ] Widget test: el login con campos vacíos muestra "El correo es obligatorio."
- [ ] Implementar el login con cabecera verde en degradado, la tarjeta y los errores por campo.
- [ ] `flutter analyze` sin errores → commit.

### Task 6: Pantallas del cliente
Tienda (banner, chips de categoría, buscador, cuadrícula), detalle de producto, carrito y checkout (método de pago), mis pedidos y su detalle, factura (descarga del PDF con `bytes` + `open_filex`) y perfil.
- [ ] Implementar → `flutter analyze` → commit.

### Task 7: Pantallas del personal
Dashboard (tarjetas de stats + gráfica), productos (lista, formulario con imagen o URL, toggle, eliminar), inventario (stock en vivo con barra de nivel, diálogo de movimiento, historial), ventas (lista, nueva venta con selector de cliente y productos, eliminar solo admin) y clientes (CRUD).
- [ ] Implementar → `flutter analyze` → commit.

### Task 8: Pantallas del administrador
Categorías, proveedores y usuarios (CRUD, cambiar rol, toggle) y reportes (selector de año, gráfica mensual, exportar PDF; el 404 de "sin datos" se muestra como mensaje).
- [ ] Implementar → `flutter analyze` → commit.

### Task 9: Verificación final
- [ ] `flutter test` → todos PASS.
- [ ] `flutter build apk --release` → genera `build/app/outputs/flutter-apk/app-release.apk`.
- [ ] Prueba contra producción: registro y login de cliente, catálogo, pedido; con credenciales del personal: dashboard y movimiento de inventario.
