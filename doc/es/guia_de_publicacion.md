# Guía de Publicación y Versionado

Esta guía describe el proceso para lanzar una nueva versión oficial del framework **Alxarafe** y hacerla disponible en Packagist.

## 1. Versionado Semántico

El proyecto sigue el estándar [Semantic Versioning 2.0.0](https://semver.org/).
El formato de versión es **MAJOR.MINOR.PATCH** (ej. `1.0.2`).

*   **MAJOR (1.x.x):** Cambios incompatibles con la API anterior (Breaking Changes).
*   **MINOR (x.1.x):** Nuevas funcionalidades compatibles hacia atrás.
*   **PATCH (x.x.1):** Corrección de errores compatibles hacia atrás.

## 2. Proceso de Publicación

Una vez que el código en la rama `main` está listo, probado y commiteado, sigue estos pasos para publicar:

### Paso 1: Crear la Etiqueta (Tag)

Git utiliza etiquetas para marcar puntos específicos en la historia como versiones.

```bash
# Crear la etiqueta localmente (ej. v1.0.1)
git tag v1.0.1 -m "Descripción breve de la versión (ej. Corrección bug en Router)"
```

### Paso 2: Subir la Etiqueta a GitHub

Las etiquetas no se suben con un `git push` normal. Debes subirlas explícitamente:

```bash
# Subir una etiqueta específica
git push origin v1.0.1

# O subir todas las etiquetas locales (con cuidado)
git push origin --tags
```

## 3. Actualización en Packagist

### Automática (Recomendado)
Si has configurado el **Webhook de GitHub** en tu cuenta de Packagist (ver configuración del repo), Packagist detectará automáticamente el nuevo tag en cuanto hagas el `push` y publicará la versión en cuestión de minutos.

### Manual
Si no tienes configurado el webhook o necesitas forzar la actualización inmediatamente:

1.  Entra en [Packagist.org](https://packagist.org/).
2.  Ve a la página de tu paquete: [alxarafe/alxarafe](https://packagist.org/packages/alxarafe/alxarafe).
3.  Haz clic en el botón verde **"Update"** a la derecha.
4.  Packagist escaneará GitHub y encontrará la nueva versión `v1.0.1`.

## 4. Verificar

Para confirmar que la versión está disponible, puedes ejecutar en cualquier proyecto local:

```bash
composer show alxarafe/alxarafe --all
```

Deberías ver la nueva versión en la lista de `versions`.

## Despliegue y reinicio de la demo pública (ALX-DEMO-001)

Las constantes son rutas absolutas independientes del directorio de ejecución:
`BASE_PATH` es la raíz pública, `APP_PATH` la raíz de la aplicación y `ALX_PATH`
la raíz del framework. Las rutas relativas de módulos registrados parten de
`APP_PATH`; se admiten rutas absolutas adicionales. Los módulos del framework
parten de `ALX_PATH/src/Modules`, con precedencia de los controladores de aplicación.

En desarrollo la raíz pública es `skeleton/public`. En Hostinger se mueve a
`public_html`, junto a `skeleton`, que conserva `Modules` y `config`. Composer se
ejecuta en la raíz del repositorio: las rutas PSR-4 a `skeleton/Modules` y
`src/Modules` siguen siendo válidas. El workflow instala las dependencias del
lock, excluye datos y cachés del artefacto, conserva configuración, subidas y
`var` remotos y recrea explícitamente `skeleton/var/cache/blade` al finalizar.
PHP necesita escritura en `APP_PATH/var/cache`; el despliegue aplica 775, que
requiere además propietario/grupo y umask adecuados en el servidor.

`php skeleton/bin/reset_demo_data.php` exige `demo.enabled: true`. Vacía los datos
de Agenda y restaura `admin`, `user`, `tester`, `gestor` y `auditor` con contraseña
`password`. Conserva roles y preferencias existentes; solo `admin` recupera la
marca de administrador. Las cuentas recreadas mantienen los valores originales
del seeder, sin rol asignado. No elimina otros usuarios. La restauración de
cuentas es transaccional e idempotente; los conflictos de nombres producen un
error explícito. El seeder genérico conserva su ejecución solo en tablas vacías.
Ambas entradas de reset rechazan instalaciones sin modo demo antes de modificar
la base de datos. `src/Scripts/reset_demo.php` sigue siendo una reconstrucción
completa, distinta del reset periódico de Agenda y cuentas. Los errores devuelven
un código distinto de cero. Los truncados de Agenda no son transaccionales en
MySQL: hay que resolver el fallo y repetir el reset.

Si la demo no tiene tablas, el reset inicializa el esquema con las migraciones
existentes. La regresión completa se ejecuta con
`docker exec -e ALX_DEMO_TEST_HOST=alxarafe_db -w /var/www/html alxarafe_php php vendor/bin/phpunit`;
crea y elimina una base de prueba con nombre único, sin usar la base configurada
de la aplicación. CI apunta esta variable a su servicio MySQL.
