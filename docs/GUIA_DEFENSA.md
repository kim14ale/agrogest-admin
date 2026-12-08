# Guía para la defensa · AgroGest Administración MVC

Esta guía explica **qué se hizo, dónde está y cómo probarlo**. Sirve para el video, para la defensa y para seguir el proyecto más adelante.

---

## 1. ¿Qué es esta entrega?

AgroGest tiene dos partes:

| Parte | Qué hace | Estado |
|---|---|---|
| **Administración** (esta entrega) | Pantallas para registrar los datos: razas, etapas, alimentos, lotes, medicamentos, animales, pesajes y parámetros | ✅ Hecha |
| **Core** (Motor de Rendimiento del Engorde) | Fórmulas que usan esos datos: GDP, ración, dosis, ICS, IEE y punto óptimo de venta | ✅ Completo: las 5 fórmulas y todos los módulos (secciones 12 y 13) |

> **Frase para la defensa:** "La administración es la puerta de entrada de los datos del Core. Si un dato entra mal, todas las fórmulas fallan; por eso los datos sensibles se validan en el servidor."

---

## 2. Tecnologías: ¿qué hace cada una?

| Tecnología | Dónde se usa | Para qué |
|---|---|---|
| **Laravel 12** (PHP) | Todo el back-end | Arquitectura MVC: modelos, controladores, validaciones, rutas, login y base de datos |
| **Blade** | `resources/views` | Las plantillas HTML de Laravel (la **V** de MVC) |
| **Vue 3** | Formulario de pesaje | El **dropdown en cascada** Lote → Animal: reacciona cuando cambias el lote y pide los animales al servidor sin recargar la página |
| **Bootstrap 5** | Estilos | Diseño de botones, tablas y formularios |
| **SQLite / MySQL** | Base de datos | SQLite por defecto (un solo archivo, fácil de desplegar). Con MySQL funciona igual cambiando el `.env` |

> **Si preguntan "¿por qué no todo en Vue?":** "Laravel genera las pantallas con Blade y uso Vue 3 en la parte interactiva, el dropdown que depende de otro. Así el admin es simple y el Core, que tendrá gráficos y cálculos en vivo, también se hará con Vue."

---

## 3. ¿Cómo funciona MVC en este proyecto?

Ejemplo real: **registrar un pesaje**.

```
 Usuario                Ruta                    Controlador               Validación                Modelo            Base de datos
   │  llena el form       │                          │                         │                       │                    │
   ├─POST /admin/weighings─►  routes/web.php ────────► WeighingController ────► WeighingRequest ──────► Weighing::create ──► tabla weighings
   │                      │                          │     @store              │ ¿peso coherente?      │                    │
   │                      │                          │                         │ ¿animal del lote?     │                    │
   │◄── vuelve la vista ──┴──────────────────────────┴─ si hay error: regresa al formulario con el mensaje (no se guarda nada)
```

| Letra | Qué es | Ejemplo en el proyecto |
|---|---|---|
| **M** – Modelo | Clase que representa una tabla y sus relaciones | `app/Models/Weighing.php` → tabla `weighings`; `belongsTo(Animal)` |
| **V** – Vista | Lo que ve el usuario | `resources/views/admin/weighings/form.blade.php` |
| **C** – Controlador | Recibe la petición, llama a la validación y al modelo, y devuelve la vista | `app/Http/Controllers/Admin/WeighingController.php` |

Además hay:
- **Form Requests** (`app/Http/Requests`): las validaciones del servidor.
- **Middleware** (`EnsureAdmin`): solo deja entrar al administrador.
- **Servicio** (`app/Services/PerformanceService.php`): aquí vive el Core (por ahora, la GDP).

---

## 4. La base de datos

### ¿Cómo se crea?

No se escribe SQL a mano. Laravel usa **migraciones**: archivos PHP que describen cada tabla.

| Archivo (`database/migrations/`) | Tablas que crea |
|---|---|
| `0001_01_01_000000_create_users_table.php` | `roles`, `users`, `sessions`, `password_reset_tokens` |
| `2026_11_05_000001_create_catalog_tables.php` | `breeds`, `feeding_stages`, `feeds`, `lots`, `medicines`, `parameters` |
| `2026_11_05_000002_create_operation_tables.php` | `animals`, `weighings`, `feedings`, `treatments`, `sales` |
| `0001_01_01_000001/2` (de Laravel) | `cache`, `jobs` (internas de Laravel) |

Comandos:
- `php artisan migrate` → crea las tablas.
- `php artisan migrate:fresh --seed` → borra todo, crea las tablas de nuevo y carga los datos de ejemplo.
- Los datos de ejemplo están en `database/seeders/DatabaseSeeder.php` (son los del Documento de Análisis: el novillo NOV-015 con 320 → 332 → 345 → 356 kg).

### ¿Dónde está y cómo la veo?

- Con SQLite, la base es **un solo archivo**: `database/database.sqlite`.
- Para verla en **VS Code**: instalar la extensión **"SQLite Viewer"** y hacer clic en el archivo. Se ven todas las tablas y sus filas.
- Otra opción: el programa gratuito **DB Browser for SQLite**.

### Las 13 tablas del diagrama entidad-relación

| Tabla | Qué guarda | ¿La usa el admin? | Relaciones (claves foráneas) |
|---|---|---|---|
| `roles` | Administrador, Veterinario, Operario | Login | — |
| `users` | Usuarios del sistema | Login | `role_id` → roles |
| `breeds` | Razas (Brahman, Angus, Charolais) | ✅ CRUD | — |
| `feeding_stages` | Etapas: rango de peso, consumo, GDP esperada, CA objetivo | ✅ CRUD | — |
| `feeds` | Alimentos: materia seca y costo | ✅ CRUD | — |
| `lots` | Corrales y su capacidad | ✅ CRUD | `feed_id` → feeds |
| `medicines` | Dosis por kg, dosis máxima, intervalo, días de retiro | ✅ CRUD | — |
| `animals` | Arete, sexo, ingreso, peso objetivo, estado | ✅ CRUD | `breed_id` → breeds, `lot_id` → lots |
| `weighings` | Pesajes | ✅ CRUD | `animal_id` → animals, `user_id` → users |
| `parameters` | Constantes del Core | ✅ Edición | — |
| `feedings` | Alimento entregado por lote | Core (siguiente entrega) | `lot_id`, `feed_id`, `user_id` |
| `treatments` | Tratamientos y fin del retiro | Core (siguiente entrega) | `animal_id`, `medicine_id`, `user_id` |
| `sales` | Ventas | Core (siguiente entrega) | `animal_id` (único), `user_id` |

> Las tablas `feedings`, `treatments` y `sales` ya existen en la base para que coincida con el diagrama entidad-relación global; sus pantallas son del Core.

---

## 5. Lo que pidió el profe → dónde está → cómo probarlo

### ✅ Requisito 1: validación en el back-end de un dato sensible

**Dato sensible elegido: el PESO**, porque todo el Core depende de él (GDP, ración, dosis, IEE y venta).

**Archivo:** `app/Http/Requests/WeighingRequest.php`

| Regla | Línea aprox. | Cómo probarlo | Mensaje que aparece |
|---|---|---|---|
| Peso entre 30 y 1 200 kg | 68 | Peso `3560` | "El campo peso debe estar entre 30 y 1200." |
| **Coherencia: máximo 3 kg por día** | 69–95 | NOV-015, fecha 04/11/2026, peso `500` | "El peso no es coherente: pasaría de 356.0 kg a 500.0 kg en 15 día(s)…" |
| El animal debe ser del lote elegido | 35–50 | (solo manipulando el formulario) | "El animal seleccionado no pertenece al lote elegido." |
| Un pesaje por día | 54–57 | Fecha 20/10/2026 para NOV-015 | "Este animal ya tiene un pesaje registrado en esa fecha." |
| Fecha no futura ni anterior al ingreso | 52–65 | Fecha 2030 | "…no puede ser una fecha futura." |

**¿Cómo demostrar que es del back-end y no de JavaScript?**
- Los formularios tienen el atributo `novalidate` (en `resources/views/components/form-card.blade.php`): el navegador **no valida nada**.
- El mensaje aparece **después de recargar la página**, con el aviso rojo "El servidor rechazó los datos".
- En el controlador, `store(WeighingRequest $request)` (línea 25): Laravel ejecuta la validación **antes** de entrar al método; si falla, nunca llega a `Weighing::create`.

**Otros datos sensibles validados en el servidor:**

| Dato | Archivo | Cómo probarlo |
|---|---|---|
| Días de retiro del medicamento | `MedicineRequest.php` | Antibiótico con `0` días de retiro → rechazado |
| Arete del animal | `AnimalRequest.php` | Arete `novillo15` (formato) o `NOV-015` (repetido) → rechazado |
| Capacidad del lote | `AnimalRequest.php` | Crear 3 animales en L-03 (capacidad 2) → el tercero se rechaza |
| Rango de etapas | `FeedingStageRequest.php` | Etapa de 300 a 500 kg → "se cruza con Engorde" |
| Parámetros del Core | `ParameterController.php` | Precio en pie `99` → rechazado |

### ✅ Requisito 2: dropdown para las claves foráneas, con cascada

- **Ningún campo pide escribir un ID.** Raza, lote, alimento y tipo de medicamento se eligen en un `<select>` (componente `resources/views/components/select.blade.php`).
- **Cascada Lote → Animal** (equivalente a país → provincia → ciudad):

| Paso | Dónde |
|---|---|
| 1. El usuario elige el lote | `resources/views/admin/weighings/form.blade.php` |
| 2. **Vue 3** detecta el cambio (`watch: lotId`, línea 67) y hace `fetch` (línea 83) | mismo archivo |
| 3. La ruta `GET /admin/lots/{lot}/animals` | `routes/web.php`, línea 29 |
| 4. El controlador devuelve en JSON los animales activos de ese lote | `WeighingController@animalsByLot`, línea 56 |
| 5. Vue llena el segundo dropdown | `v-for="a in animals"` |
| 6. Al guardar, el servidor vuelve a comprobar que el animal sea de ese lote | `WeighingRequest.php` |

**Cómo probarlo:** Pesajes → Registrar pesaje → elegir **L-01** (aparecen NOV-008 y NOV-019) → cambiar a **L-02** (aparecen NOV-011, NOV-012, NOV-015 y NOV-022).

### ✅ Requisito 3: Git con un buen README

- 8 commits, uno por etapa del trabajo (`git log` o la pestaña *Commits* en GitHub).
- `README.md`: descripción, tecnologías, módulos, validaciones, cascada, estructura, instalación y despliegue.

### ✅ Requisito 4: desplegado

- `Dockerfile` + `docker/start.sh` + `render.yaml` → se publica en Render.
- Al arrancar, `start.sh` crea la base, ejecuta las migraciones y carga los datos de ejemplo.

### Extra: el admin ya alimenta al Core

En **Animales**, la columna **GDP (Core)** se calcula con regresión lineal (`app/Services/PerformanceService.php`, línea 19). Si registras un pesaje nuevo, la GDP cambia. NOV-015 da **0.81 kg/día**, igual que el Documento de Análisis.

---

## 6. Mapa de archivos (lo que se programó)

```
app/
├── Casts/PlainDate.php                  Guarda las fechas como AAAA-MM-DD (sin hora)
├── Console/Commands/UserCount.php       Lo usa el despliegue para saber si hay que cargar datos
├── Http/
│   ├── Controllers/
│   │   ├── AuthController.php           Login y logout
│   │   └── Admin/                       Un controlador por módulo (CRUD)
│   │       ├── DashboardController.php
│   │       ├── BreedController.php  FeedController.php  FeedingStageController.php
│   │       ├── LotController.php    MedicineController.php
│   │       ├── AnimalController.php                       (muestra la GDP del Core)
│   │       ├── WeighingController.php                     (incluye la cascada en JSON)
│   │       └── ParameterController.php
│   ├── Middleware/EnsureAdmin.php       Solo el rol admin entra (los demás ven error 403)
│   └── Requests/                        🚨 VALIDACIONES DEL BACK-END
│       ├── WeighingRequest.php          ← dato sensible: el peso
│       ├── AnimalRequest.php  MedicineRequest.php  FeedingStageRequest.php
│       └── LotRequest.php  FeedRequest.php  BreedRequest.php
├── Models/                              Un modelo por tabla, con sus relaciones
└── Services/PerformanceService.php      Core: GDP por regresión lineal
database/migrations/                     Creación de las 13 tablas
database/seeders/DatabaseSeeder.php      Datos de ejemplo
lang/es/validation.php                   Mensajes de error en español
resources/views/
├── layouts/app.blade.php                Menú lateral y estructura
├── components/                          Campos, dropdowns y formularios reutilizables
├── auth/login.blade.php
└── admin/<módulo>/index|form.blade.php  Listado y formulario de cada módulo
routes/web.php                           Todas las rutas
public/js/vue.global.prod.js             Vue 3
Dockerfile, docker/start.sh, render.yaml Despliegue
```

---

## 7. Cómo correrlo en tu computadora (Windows)

1. Instala **Laravel Herd** (herd.laravel.com, gratis). Trae PHP y Composer.
2. Instala **Visual Studio Code** (code.visualstudio.com).
3. Descomprime el proyecto, por ejemplo en `Documentos\agrogest-admin`.
4. En VS Code: **Archivo → Abrir carpeta** → elige `agrogest-admin`.
5. Abre la terminal de VS Code (**Terminal → Nueva terminal**) y ejecuta uno por uno:
   ```
   composer install
   copy .env.example .env
   php artisan key:generate
   php artisan migrate --seed
   php artisan serve
   ```
   En `migrate --seed`, si pregunta "Would you like to create it?", responde **yes**.
6. Abre `http://127.0.0.1:8000` y entra con `admin@agrogest.com` / `Admin2026*`.
7. Para ver la base de datos: instala la extensión **SQLite Viewer** en VS Code y abre `database/database.sqlite`.
8. Para volver a los datos iniciales: `php artisan migrate:fresh --seed`.

---

## 8. Lista de verificación antes de entregar

- [ ] Login con el admin funciona; el veterinario recibe "403".
- [ ] La cascada cambia los animales al cambiar de lote.
- [ ] Peso `500` para NOV-015 → error del servidor.
- [ ] Peso `368` → se guarda y la GDP de NOV-015 cambia en **Animales**.
- [ ] Antibiótico con 0 días de retiro → error.
- [ ] El repositorio en GitHub es **público** y tiene el README.
- [ ] La página de Render abre y permite iniciar sesión.

---

## 9. Guion del video (5–7 minutos)

1. **Intro:** qué es AgroGest y qué es el Core (30 s).
2. **Login** como admin; menciona que el veterinario no puede entrar.
3. **Inicio:** tabla "¿Qué alimenta cada catálogo en el Core?".
4. **Base de datos:** muestra las migraciones o la base en SQLite Viewer y las relaciones.
5. **Dropdowns:** Animales → Nuevo animal (raza y lote son listas).
6. **Cascada con Vue 3:** Pesajes → Registrar: L-01 y luego L-02.
7. **Validación en el back-end:** peso 500 → error. Explica `novalidate` y muestra `WeighingRequest.php`. Luego 368 → se guarda → la GDP cambia en Animales.
8. **Otro dato sensible:** antibiótico con 0 días de retiro.
9. **GitHub:** commits y README. **Render:** el enlace funcionando.

---

## 10. Preguntas probables y respuestas

**¿Por qué el peso es el dato sensible?**
Porque todas las fórmulas del Core salen de él. Si alguien escribe 3560 en lugar de 356, la GDP, la ración, la dosis del medicamento y la recomendación de venta salen mal.

**¿Por qué no basta con validar en JavaScript?**
Porque el usuario puede desactivar JavaScript o enviar el formulario con otra herramienta (Postman, las herramientas del navegador). El servidor es el único lugar donde no se puede saltar la validación.

**¿Cómo sabe el sistema que el peso no es coherente?**
Busca el pesaje anterior del animal, calcula cuántos kg cambió por día y lo compara con el parámetro `max_daily_change_kg` (3 kg/día). Ese límite se puede cambiar en Parámetros del Core.

**¿Qué es un Form Request?**
Una clase de Laravel que contiene las reglas de validación. Se pone como parámetro del método del controlador (`store(WeighingRequest $request)`) y Laravel la ejecuta antes de entrar al método.

**¿Qué pasa si alguien cambia el ID del animal en el HTML?**
El servidor valida que el animal exista (`exists:animals,id`) y que pertenezca al lote elegido. Si no, rechaza el pesaje.

**¿Cómo funciona la cascada?**
Vue 3 observa el dropdown de lote (`watch`). Cuando cambia, hace una petición `fetch` a `/admin/lots/{lote}/animals`, el controlador devuelve los animales en JSON y Vue llena el segundo dropdown con `v-for`.

**¿Qué es una migración?**
Un archivo PHP que describe cómo crear una tabla. Con `php artisan migrate` Laravel crea todas las tablas en la base de datos, sea SQLite o MySQL.

**¿Qué es un seeder?**
Un archivo que carga datos iniciales de ejemplo con `php artisan db:seed`.

**¿Qué es Eloquent?**
El ORM de Laravel: permite trabajar con las tablas como objetos (`Animal::create([...])`, `$animal->weighings`) sin escribir SQL.

**¿Cómo se calcula la GDP?**
Con regresión lineal por mínimos cuadrados sobre todos los pesajes del animal: `GDP = [n·Σ(d·p) − Σd·Σp] ÷ [n·Σd² − (Σd)²]`. Está en `PerformanceService::calculateGdp`.

**¿Por qué SQLite y no MySQL?**
SQLite es un solo archivo y facilita el despliegue gratuito. El código es el mismo: solo cambia `DB_CONNECTION` en el `.env`, y funciona con MySQL.

---

## 11. Glosario rápido

| Término | Significado |
|---|---|
| CRUD | Crear, leer, actualizar y eliminar registros |
| Clave foránea (FK) | Campo que apunta al ID de otra tabla (ej. `lot_id`) |
| Middleware | Filtro que se ejecuta antes del controlador (ej. "¿es admin?") |
| Ruta | Dirección web que apunta a un método del controlador |
| JSON | Formato de datos que el servidor envía a Vue |
| `novalidate` | Atributo que desactiva la validación del navegador |
| Commit | Una "foto" guardada del código en Git |
| Deploy | Publicar la aplicación en internet |

---

## 12. Avance del Core: qué se hizo y cómo demostrarlo

### Qué se programó

| Pieza | Archivo | Para qué |
|---|---|---|
| Motor de cálculo | `app/Services/PerformanceService.php` | Las 5 fórmulas del documento, con fecha de corte |
| Panel de rendimiento | `PerformanceController.php` + `resources/views/core/performance.blade.php` | IEE y recomendación de todos los animales |
| Ficha del animal | `AnimalController@show` + `core/animal.blade.php` | Todos los cálculos de un animal |
| Tratamientos | `TreatmentController.php` + `TreatmentRequest.php` + `core/treatments/` | Dosis exacta, retiro, intervalo, stock e ICS |
| Alimentación | `FeedingController.php` + `FeedingRequest.php` + `core/feedings/` | Ración por lote y alimento entregado |
| Roles | `app/Http/Middleware/EnsureRole.php` + `routes/web.php` | Admin: todo · Veterinario: panel y tratamientos · Operario: pesajes y alimentación |

### Cómo se conectan las fórmulas

```
Pesaje ──► GDP (regresión) ──► Factor de ajuste ──► Ración ──► Costo diario ──┐
   │                                                                            ├──► Punto óptimo de venta
   ├──► Dosis exacta ──► ICS ──► Salud (S) ──┐                Ingreso diario ──┘
   │                     Retiro ─────────────┼──────────────► bloquea la venta
Alimentación ──► Conversión alimenticia (A) ─┤
Costos ──► Margen (E) ───────────────────────┴──► IEE (0–100) y clasificación
```

### Demostración del avance (3 minutos)

1. **Panel de rendimiento:** aparecen los 4 tipos de recomendación: NOV-008 *Listo para venta*, NOV-015 *Continuar engorde*, NOV-019 *Bloqueado por retiro* y NOV-022 *Vender ahora*.
2. **Ficha de NOV-015:** los mismos números del documento (GDP 0.81, ración 31.2 kg, ICS 1.95, IEE 85.0, faltan 117 días).
3. **Ficha de NOV-022:** engorda solo 0.31 kg/día; su alimento cuesta $1.08 al día y solo gana $0.72: el sistema recomienda venderlo.
4. **Registrar tratamiento:** L-02 → NOV-015 → Ivermectina. Antes de guardar, Vue muestra la dosis 35.6 ml, el retiro de 28 días y el ICS 1.95 → 2.95. Al guardar, NOV-015 pasa a *Bloqueado por retiro* en el panel.
5. **Alimentación:** la ración diaria recomendada de cada lote.

### Preguntas probables del avance

**¿Por qué los números cambian si registro un pesaje?**
Porque todo sale del pesaje: la GDP cambia, eso cambia el factor de ajuste, la ración, el costo diario, el IEE y la recomendación.

**¿Por qué el ICS baja con el tiempo?**
Porque cada medicamento "pesa" menos cada día: `e^(−0.05·t)`. Un antibiótico de ayer pesa casi 3; uno de hace dos semanas, la mitad.

**¿Quién calcula la dosis?**
El servidor, con el último peso del animal. El veterinario no la escribe: así no se puede aplicar de más ni de menos.

**¿Por qué los datos de ejemplo tienen fechas de hoy?**
El seeder usa fechas relativas (el animal ingresó hace 45 días), para que la demostración siempre dé los números del documento.


---

## 13. Entrega final: lo que se agregó para completar el alcance

| Requisito del documento | Dónde está | Cómo demostrarlo |
|---|---|---|
| Gestionar usuarios y su rol | `UserController.php`, `UserRequest.php` | Usuarios → Nuevo: guardar vacío muestra los errores del servidor; Kim Ramos no puede quitarse el rol ni desactivarse |
| Registrar venta; calcula el total y la bloquea si hay retiro | `SaleController.php`, `SaleRequest.php` | Ventas → Registrar: L-01 → NOV-019 aparece **"Venta bloqueada"**; NOV-008 se vende y el total lo calcula el servidor |
| Cédula/RUC del comprador | `app/Rules/EcuadorianId.php` | 1710034066 → "dígito verificador no coincide"; 1710034065 → válida |
| Animales marcados para revisión | `PerformanceController@review` | Menú → Animales en revisión: NOV-012 con ICS 6.75 en rojo |
| Panel con CA | `core/performance.blade.php` | Columna CA (NOV-015 = 10.63) |
| Tarea programada diaria | `app/Console/Commands/CoreDailyUpdate.php`, `routes/console.php` | Botón "Ejecutar tarea diaria ahora" o `php artisan core:actualizar` |
| Historial de pesajes con su GDP | `components/weight-chart.blade.php` | Ficha del NOV-015: puntos, recta de la regresión y proyección a 450 kg |

### Cómo valida la cédula el sistema (módulo 10)

1. Los 2 primeros dígitos deben ser una provincia (01 a 24, o 30).
2. Los 9 primeros dígitos se multiplican alternando por 2 y 1; si un producto pasa de 9, se le resta 9.
3. Se suman; el dígito verificador es `(10 − suma mod 10) mod 10` y debe ser igual al décimo dígito.
4. El RUC de persona natural es la cédula + `001`. El de sociedades usa módulo 11 con coeficientes 4,3,2,7,6,5,4,3,2.

### Preguntas probables de la entrega final

**¿Qué pasa si intento vender un animal con medicamento en su cuerpo?**
El servidor lo rechaza con "VENTA BLOQUEADA" y la fecha en que termina el retiro. La regla está en `SaleRequest::after()` y usa `PerformanceService::activeWithdrawal()`.

**¿Quién calcula el total de la venta?**
El servidor: `peso × precio`. El formulario solo muestra una vista previa con Vue 3.

**¿Qué hace la tarea diaria?**
Recalcula el ICS, el IEE y la recomendación de cada animal; pasa a "Listo para venta" a los que llegaron al peso objetivo sin retiro, devuelve a "En engorde" a los que tienen retiro, y cuenta los animales en revisión.

**¿Por qué no se puede borrar al único administrador?**
Porque el sistema quedaría sin nadie que pueda gestionar usuarios ni catálogos.
