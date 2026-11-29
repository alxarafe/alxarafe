# Preference resolution publication checkpoint / Punto de control de publicacion

Commit under review / Commit revisado: `6aeacbda815f2c703fe6a585b604f079ca1eda55`

Status / Estado: **the demonstrated Alxarafe blockers were corrected in the follow-up change; final validation passed / los bloqueos demostrados de Alxarafe se corrigieron en el cambio posterior y la validacion final fue correcta**.

The initial audit below is retained as recovery history. Its blocker list is superseded by the correction outcome appended at the end. / La auditoria inicial se conserva como historial de recuperacion. Su lista de bloqueos queda reemplazada por el resultado de correccion añadido al final.

## English

### Functional contract

- Effective theme and language must resolve independently in this order: valid personal cookie, authenticated user's valid persisted value, valid global configuration, safe fallback (`default` for theme and `Trans::FALLBACK_LANG` for language).
- Anonymous selectors may write only the requested preference cookie. They must never persist `config.json`.
- Authenticated selectors must persist only the requested field on that user and keep the matching cookie aligned.
- Login must discard anonymous preferences before resolving the authenticated user's preferences.
- Logout must discard personal preference state so the next resolution uses genuine global configuration.
- Consumers and templates must receive the same effective values; they must not implement another precedence chain.

### Responsibilities

- `PreferenceResolver`: validates candidates and computes effective theme/language. In the candidate it also persists `User`, emits HTTP cookies, mutates `$_COOKIE`, expires cookies, and synchronizes login state.
- `Auth`: establishes/removes authentication and invokes preference transition operations at login/logout.
- `AuthController`: validates request shape, delegates preference changes, and redirects.
- `WebDispatcher`: establishes the authenticated request context, resolves both values before controller construction, and initializes `Trans`.
- `ViewController`, `Template`, `ThemeManager`, and Blade templates: consume effective values only.
- `User`: owns persisted preference attributes. It must not inspect request cookies or act as the request-level resolver.

The read precedence is substantially centralized, but the class named `PreferenceResolver` currently has resolver, persistence, and raw HTTP-cookie responsibilities. Its public API is easy to call incorrectly: callers must know whether to pass `Auth::$user`; `synchronizeForUser()` relies on cookies having been cleared first; `setTheme()`/`setLanguage()` return `true` without reporting a failed `setcookie()`; and the methods depend implicitly on superglobals, bootstrap constants, filesystem/DB-backed availability lists, and global configuration.

### Architectural decisions

- Keep one canonical validation and resolution policy for theme and language.
- Do not make `User::getTheme()` or `User::getLanguage()` depend on the current HTTP request. An entity representing user B must not return user A's cookie. Architecturally, persisted-value access should be explicit (raw attributes or future nullable methods such as `getPreferredTheme()` / `getPreferredLanguage()`), while request-effective values belong to the preference service.
- For compatibility with v0.6.11, do not silently redefine the existing getters in this release. Restore their previous cookie-free semantics, then introduce explicitly named persisted/effective APIs in a separately documented change.
- Keep persistence and cookie emission behind a request/application service or rename/split the current class so that “resolver” is a pure read policy. A minimal release correction may retain one class, but its contract must distinguish pure resolution from state transitions and must obtain an authenticated user safely.
- Templates should preferably receive `activeTheme` and `activeLanguage` from the dispatcher/controller instead of reaching into `Auth`, `$_COOKIE`, and infrastructure statics.
- Personal preferences must never call `Config::setConfig()`. The candidate complies with this inside Alxarafe.

### Compatibility with Alxarafe v0.6.11 and Chascarrillo v0.8.17

- Cookie names remain `alx_theme` and `alx_lang`; lifetime remains 30 days (2,592,000 seconds); path remains `/`; domain remains omitted/host-only. New attributes are `SameSite=Lax`, `HttpOnly=true`, and a dynamically detected `Secure` flag.
- `SameSite=Lax` is suitable for the redirect flow. `Secure` detection works for direct HTTPS and an exact `X-Forwarded-Proto: https`, but assumes that header is trusted and does not handle comma-separated/case variants. Authentication cookies still force `secure=false`, so policy is inconsistent.
- Changing preference cookies to `HttpOnly` is publicly observable. Existing JavaScript recovery buttons that assign `document.cookie = 'alx_theme=default; path=/'` can no longer be relied upon. Preference cookies contain no secret; either keep the old script-readable contract for compatibility or replace every JavaScript writer with a server endpoint before enabling `HttpOnly`.
- `ThemeManager::getActiveSkin()` no longer honors its constructor's `THEME_SKIN`/`activeSkin` contract. This is a public behavioral incompatibility with v0.6.11, even though Chascarrillo often masks it by also mutating the in-memory config.
- `User::getTheme()` and `User::getLanguage()` now include the current request cookie, changing their public semantics and creating cross-user leakage when called on a user other than the authenticated subject.
- Chascarrillo v0.8.17 is locked to Alxarafe v0.6.11 in `composer.lock` (constraint `^0.6.7`). It retains `$_SESSION['alx_theme_test']`, the `alx_theme_test` cookie, direct writes to `alx_theme`, direct user persistence, and an in-memory mutation of `config->main->theme` during bootstrap.
- Temporary `alx_theme_test` compatibility is incomplete. Alxarafe login/logout clears only `alx_theme`/`alx_lang`; it does not clear Chascarrillo's legacy cookie/session. Consequently a legacy anonymous theme can become the runtime “global” value, survive logout, and reappear. Chascarrillo must migrate/clear legacy state and stop mutating global config before its dependency is updated.
- Cookie calls occur before the normal selector/login/logout redirects, so they can be emitted in ordinary flows. Login emits expiration headers and then replacement headers for the same two names in one response. Raw `setcookie()` results are ignored, and `$_COOKIE` is still mutated if headers were already sent, so server state can disagree with the browser. Theme-error recovery can be reached after rendering has started.

### Files changed (16)

1. `Tests/Unit/PreferenceResolverTest.php`
2. `src/Infrastructure/Auth/Auth.php`
3. `src/Infrastructure/Auth/PreferenceResolver.php`
4. `src/Infrastructure/Http/Controller/Trait/ViewTrait.php`
5. `src/Infrastructure/Http/Controller/ViewController.php`
6. `src/Infrastructure/Persistence/Frontend/ThemeManager.php`
7. `src/Infrastructure/Persistence/Template.php`
8. `src/Infrastructure/Tools/Dispatcher/WebDispatcher.php`
9. `src/Modules/Admin/Controller/AuthController.php`
10. `src/Modules/Admin/Controller/ConfigController.php`
11. `src/Modules/Admin/Model/User.php`
12. `templates/partial/head.blade.php`
13. `templates/partial/lang_switcher.blade.php`
14. `templates/partial/layout/main.blade.php`
15. `templates/partial/theme_switcher.blade.php`
16. `templates/themes/cyberpunk/partial/layout/main.blade.php`

### Existing tests and validation

- Previously reported full validation: 74 tests, 226 assertions, PHPStan clean, and `git diff --check` clean.
- The new unit file has seven tests covering normal precedence, invalid candidates/fallbacks, anonymous independence, authenticated persistence/independence, basic login/logout behavior, rejection of invalid changes, and absence of global-config writes.
- This review reconfirmed `git diff v0.6.11..6aeacbda --check` as clean and performed a complete static diff review.
- The focused PHPUnit file could not be rerun here because installed Composer dependencies require PHP >= 8.4 while the available CLI is PHP 8.3.6. No dependency or `vendor/` change was made.
- Missing tests: invalid auth token with an existing user id; resolving another user's getters; failed user save and failed/header-late cookie emission; `THEME_SKIN`; legacy `alx_theme_test` cookie/session; login/logout integration through redirects; multiple sequential users in one browser; and theme-error recovery loops.

### Risks found

1. **Release blocker — unauthenticated user leakage/isolation.** `Auth::isLogged()` assigns `Auth::$user` before comparing the token and does not clear it on mismatch. The dispatcher locally uses `null`, but later consumers call `PreferenceResolver(... Auth::$user)` directly. A request with a real user id and invalid token can therefore use that user's theme/language.
2. **Release blocker — entity/request coupling.** The changed `User` getters are affected by the current cookie and can return the wrong effective preference for arbitrary user objects.
3. **Release blocker for Chascarrillo adoption — legacy state.** `alx_theme_test` session/cookie survives framework login/logout and bootstrap rewrites the in-memory global theme, violating the intended logout result and potentially the login transition for users without a valid persisted theme.
4. **High — recovery persistence and redirect loop.** `ViewTrait` changes a logged-in user's persisted theme to `default` on a render exception. If saving fails, the non-default cookie remains and the same redirect can repeat. Recovery should not rewrite the profile and must have a request/session loop guard.
5. **High — public compatibility.** `ThemeManager` ignores `THEME_SKIN`; the `User` getters change semantics; `HttpOnly` invalidates existing client-side cookie writers.
6. **Medium — response correctness.** Cookie emission is not represented in a response, failures are ignored, login sends delete-then-set pairs, and mutation of `$_COOKIE` can conceal emission failure.
7. **Medium — interface/placement.** A class under `Infrastructure\\Auth` named only as a resolver also owns Eloquent persistence and HTTP mechanics. The implicit static/global context makes correct use harder than its signatures suggest.
8. **Medium — CSRF/open redirect inheritance.** Preference-changing GET endpoints remain CSRF-capable under top-level `SameSite=Lax` navigation, and redirects accept `HTTP_REFERER` (plus the existing login redirect input) without same-origin validation. These are not newly introduced patterns, but the new service preserves them.
9. **Low — repeated work.** Resolution logic itself is no longer duplicated, but several templates/controllers recalculate it and perform availability discovery repeatedly. Injecting the two resolved values once would be simpler and clearer.

### Exact next step

Create one corrective commit in Alxarafe before publishing: clear `Auth::$user` on every failed authentication result and expose/use a safe authenticated-user accessor; restore cookie-free v0.6.11 behavior for `User` getters and preserve or explicitly migrate `ThemeManager::THEME_SKIN`; make theme-error recovery clear only the request preference without persisting the user and add a loop guard; decide and consistently implement the public `HttpOnly` contract; make cookie-write failure observable; then add the missing focused tests above. After that passes targeted tests, PHPStan, and `diff --check`, prepare a coordinated Chascarrillo change that migrates and expires `alx_theme_test`, removes the in-memory global-config override and direct preference persistence, and only then update its Alxarafe lock.

## Espanol

### Contrato funcional

- Tema e idioma efectivos se resuelven de forma independiente: cookie personal valida, valor persistido valido del usuario autenticado, configuracion global valida y fallback seguro (`default` / `Trans::FALLBACK_LANG`).
- Los selectores anonimos solo escriben la cookie solicitada y nunca guardan `config.json`.
- Los selectores autenticados persisten solo el campo solicitado del usuario y sincronizan su cookie.
- El login descarta preferencias anonimas antes de resolver las del usuario; el logout descarta el estado personal para recuperar la configuracion global real.
- Consumidores y plantillas usan los mismos valores efectivos, sin cadenas de precedencia alternativas.

### Responsabilidades y decisiones

- `PreferenceResolver` centraliza correctamente validacion y precedencia, pero actualmente tambien guarda `User`, emite cookies HTTP, modifica `$_COOKIE`, borra cookies y sincroniza login. El nombre y la interfaz no expresan toda esa responsabilidad ni el contexto global implicito.
- `Auth` debe proporcionar exclusivamente un usuario autenticado valido y coordinar las transiciones de login/logout.
- `AuthController` debe delegar el cambio y redirigir; dispatcher/controladores/plantillas deben consumir valores ya resueltos.
- `User` debe representar atributos persistidos, no consultar cookies de la peticion. Por arquitectura convienen accesores persistidos explicitos y resolucion efectiva en el servicio. Por compatibilidad con v0.6.11, en este cambio deben restaurarse los getters publicos a su semantica anterior sin cookie y plantear nombres nuevos en una evolucion documentada.
- No hay escritura de `Config::setConfig()` desde los selectores personales del candidato; este punto se cumple dentro de Alxarafe.
- Ockham se cumple parcialmente: hay una sola politica, pero demasiadas responsabilidades y llamadas estaticas repetidas. Inyectar `activeTheme` y `activeLanguage` una sola vez simplificaria consumidores y plantillas.

### Compatibilidad

- Se conservan nombres (`alx_theme`, `alx_lang`), 30 dias, ruta `/` y dominio omitido/host-only. Se incorporan `SameSite=Lax`, `HttpOnly=true` y `Secure` detectado por HTTPS o `X-Forwarded-Proto === https`.
- `SameSite=Lax` encaja con redirecciones. La deteccion de proxy requiere confianza y no contempla listas/cambios de mayusculas; ademas las cookies de autenticacion siguen con `secure=false`.
- `HttpOnly` rompe la expectativa publica de los botones JavaScript existentes que intentan restablecer `alx_theme` con `document.cookie`.
- `ThemeManager::getActiveSkin()` deja de respetar `THEME_SKIN`/`activeSkin`, incompatible en comportamiento con v0.6.11.
- Los getters de `User` cambian publicamente al incluir la cookie de la peticion.
- Chascarrillo v0.8.17 sigue fijado a Alxarafe v0.6.11 y conserva sesion/cookie `alx_theme_test`, escritura directa de `alx_theme`, persistencia directa de usuario y mutacion en memoria de la configuracion global. Esa compatibilidad temporal no queda cerrada: login/logout de Alxarafe no elimina el estado legado y logout puede volver al tema anonimo, no al global real.
- En los flujos normales las cookies se emiten antes de redirigir. Sin embargo se ignora el resultado de `setcookie()`, se modifica `$_COOKIE` aunque los headers fallen y login emite primero borrados y despues altas para los mismos nombres.

### Pruebas existentes

- Validacion completa previa informada: 74 pruebas, 226 aserciones, PHPStan correcto y `git diff --check` correcto.
- Las siete pruebas nuevas cubren precedencia normal, invalidos/fallbacks, independencia anonima, persistencia e independencia autenticada, login/logout basico, rechazo de cambios invalidos y ausencia de escritura global.
- Esta revision volvio a comprobar que el diff no contiene errores de whitespace y reviso estaticamente los 16 archivos completos.
- No pudo repetirse ni siquiera el fichero focalizado porque el `vendor/` instalado exige PHP >= 8.4 y el CLI disponible es 8.3.6; no se modificaron dependencias.
- Faltan casos de token invalido, getters sobre otro usuario, fallo de `save()`/headers, `THEME_SKIN`, `alx_theme_test`, integracion real de redirecciones, usuarios consecutivos y bucle de recuperacion de tema.

### Riesgos encontrados

1. **Bloqueante — aislamiento:** `Auth::isLogged()` deja `Auth::$user` cargado aunque el token sea incorrecto; consumidores posteriores lo pasan al resolver y pueden aplicar preferencias de un usuario no autenticado.
2. **Bloqueante — mezcla entidad/peticion:** getters de cualquier `User` quedan contaminados por la cookie del visitante actual.
3. **Bloqueante para actualizar Chascarrillo:** `alx_theme_test` sobrevive a login/logout y altera la configuracion global en memoria.
4. **Alto — recuperacion:** un error de tema persiste `default` en el perfil; si `save()` falla, puede repetirse la redireccion indefinidamente.
5. **Alto — compatibilidad publica:** se ignora `THEME_SKIN` y `HttpOnly` inutiliza escritores JavaScript existentes.
6. **Medio — respuesta HTTP:** no se observan fallos de cookie y el estado PHP puede divergir del navegador.
7. **Medio — interfaz:** `Infrastructure\\Auth\\PreferenceResolver` mezcla resolucion, Eloquent y HTTP con dependencias globales no visibles.
8. **Medio — seguridad heredada:** endpoints GET modifican estado y los destinos de redireccion no se restringen al mismo origen.
9. **Bajo — repeticion:** la politica no se duplica, pero se recalcula varias veces en consumidores y plantillas.

### Siguiente paso exacto

Crear un unico commit correctivo en Alxarafe antes de publicar: limpiar Auth::$user en todo fallo de autenticacion; restaurar los getters de User sin cookie; preservar THEME_SKIN; recuperar temas sin persistir el perfil y con guard anti-bucle; conservar HttpOnly mediante el endpoint servidor; propagar fallos de cookies; y añadir las regresiones. Despues, preparar por separado la migracion alx_theme_test de Chascarrillo.

## Correction outcome / Resultado de la correccion

### English

#### Changes and decisions

- Auth::isLogged() now clears Auth::$user before doing any work, loads a local candidate, catches every Throwable, compares the stored and supplied tokens, and publishes the candidate only after successful verification. The PHPUnit test-user bypass is used only when no authentication cookie is present, so authentication-cookie regressions exercise the real path.
- The regression test proves that a known user id plus a forged token neither authenticates nor exposes that user's theme/language.
- User::getTheme() and User::getLanguage() have their v0.6.11 cookie-free semantics again. Request-effective preferences remain the responsibility of PreferenceResolver; no new public entity accessor was introduced.
- Invalid preference cookies are ignored and an expiration header is requested. The in-process cookie is removed only when setcookie() reports success.
- Cookie write/expiration helpers return bool. Public set, clear, and synchronization operations now propagate cookie success/failure instead of reporting unconditional success.
- THEME_SKIN is treated as the legacy global theme input inside the canonical resolver. ThemeManager therefore retains its documented behavior without adding a second precedence implementation.
- Theme-template recovery never passes a user to setTheme(): it replaces only the request preference with the safe default cookie, redirects once with _alx_theme_recovery=1, and propagates the original error if fallback rendering also fails or cookie emission is impossible.
- HttpOnly remains enabled. The two server-owned document.cookie reset buttons were plain PHP/Blade markup, not generated TypeScript. They now call the existing Admin/Auth/setTheme?theme=default server endpoint.
- No Chascarrillo file, compiled JavaScript/TypeScript asset, dependency, or vendor/ file was modified.

#### Correction diff

Production and regression changes affect:

1. src/Infrastructure/Auth/Auth.php
2. src/Infrastructure/Auth/PreferenceResolver.php
3. src/Infrastructure/Http/Controller/Trait/ViewTrait.php
4. src/Infrastructure/Tools/Dispatcher/WebDispatcher.php
5. src/Modules/Admin/Model/User.php
6. src/Modules/Admin/Templates/page/error.blade.php
7. Tests/Unit/PreferenceResolverTest.php
8. docs/work/preference-resolution.md

#### Final validation

- Focused preference regressions in Docker, PHP 8.5.10: 12 tests, 59 assertions, all passing.
- Complete suite in Docker, PHP 8.5.10: 79 tests, 248 assertions, all passing.
- PHPStan on all five changed production PHP files: no errors.
- PHP syntax checks and git diff --check: clean.
- Search outside vendor/ and docs/audit/: no remaining JavaScript writer of alx_theme; historical mentions exist only in this checkpoint.
- A Docker CLI regression with headers already sent returned false and left alx_theme absent from $_COOKIE.
- vendor/ remained untouched.

#### Remaining risks and scope

- Chascarrillo's temporary alx_theme_test migration remains pending by explicit scope.
- Legacy authentication-cookie security policy, composite proxy headers, DebugBar, CHR-02, and docs/audit/ remain unchanged.
- Preference-changing GET endpoints and referer-based redirects are inherited risks recorded by the audit; they were not part of the demonstrated blockers corrected here.
- PreferenceResolver still combines resolution, persistence, and HTTP cookie mechanics. Its redesign was explicitly deferred.

#### Exact next step

Commit this validated correction on top of immutable recovery commit 6aeacbda as “fix: enforce preference isolation and recovery”. Do not publish, tag, deploy, change versions, or update Chascarrillo yet.

### Espanol

#### Cambios y decisiones

- Auth::isLogged() limpia primero Auth::$user, carga un candidato local, captura cualquier Throwable, compara los tokens y solo publica el candidato tras validarlo. El usuario simulado de PHPUnit solo se activa sin cookies de autenticacion.
- La regresion demuestra que conocer un ID y enviar un token falsificado no autentica ni permite aplicar las preferencias de ese usuario.
- Los getters de User recuperan la semantica sin cookies de v0.6.11. La preferencia efectiva de peticion se obtiene exclusivamente mediante PreferenceResolver; no se añadieron accesores publicos.
- Una cookie invalida se ignora y se solicita su caducidad. $_COOKIE solo cambia si setcookie() confirma exito, y las operaciones propagan correctamente su resultado booleano.
- THEME_SKIN se interpreta como entrada global heredada dentro del resolver canonico, sin duplicar precedencias en ThemeManager.
- La recuperacion de plantilla nunca persiste default en el usuario: escribe solo la cookie segura, redirige una vez con _alx_theme_recovery=1 y propaga el error si falla tambien el fallback o no puede emitirse la cookie.
- Se conserva HttpOnly. Los dos botones eran HTML literal en PHP/Blade, no codigo compilado desde TypeScript, y ahora usan el endpoint servidor existente.
- No se modificaron Chascarrillo, assets JavaScript/TypeScript compilados, dependencias ni vendor/.

#### Validacion final

- Regresiones focalizadas en Docker/PHP 8.5.10: 12 pruebas, 59 aserciones.
- Suite completa en Docker/PHP 8.5.10: 79 pruebas, 248 aserciones.
- PHPStan sobre los cinco PHP de produccion modificados: sin errores.
- Sintaxis PHP y git diff --check: correctos.
- No quedan escritores JavaScript de alx_theme fuera de menciones historicas de este checkpoint.

#### Riesgos restantes y siguiente paso

Permanecen fuera de alcance la migracion alx_theme_test de Chascarrillo, las cookies de autenticacion heredadas, proxies compuestos, DebugBar, CHR-02, docs/audit/, los endpoints GET/referer heredados y el rediseño de PreferenceResolver.

El siguiente paso exacto es crear sobre 6aeacbda el commit local “fix: enforce preference isolation and recovery”, sin publicar, etiquetar, desplegar, cambiar versiones ni actualizar Chascarrillo.
