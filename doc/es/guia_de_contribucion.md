# Guía de Contribución y Desarrollo

Esta guía detalla cómo configurar un entorno de desarrollo local para trabajar en el framework **Alxarafe**.

## Entorno de Desarrollo (Monorepo)

Para facilitar el desarrollo y las pruebas sin necesidad de publicar paquetes en Packagist, el repositorio incluye una aplicación de demostración en la carpeta `skeleton/`.

Esta aplicación está configurada para utilizar el código fuente del framework (`src/`) directamente desde el disco local, gracias a la funcionalidad de repositorios tipo `path` de Composer.

### Estructura

*   `src/`: Código fuente del framework (lo que estás editando).
*   `skeleton/`: Aplicación de demostración para probar tus cambios.
    *   `skeleton/Modules/`: Módulos de la aplicación de prueba.
    *   `skeleton/public/`: Punto de entrada web.

## Configuración Inicial

1.  Abre una terminal y dirígete a la carpeta `skeleton`:
    ```bash
    cd skeleton
    ```

2.  Instala las dependencias (esto enlazará el framework local):
    ```bash
    composer install
    ```

3.  Verifica que se ha creado el enlace simbólico. En `skeleton/vendor/alxarafe/alxarafe` deberías ver un enlace simbólico apuntando a la raíz del repositorio.

## Ejecución del Servidor de Pruebas

Para levantar la aplicación de demostración, puedes utilizar el servidor web integrado de PHP:

```bash
# Desde la carpeta skeleton/
php -S localhost:8080 -t public
```

Ahora abre tu navegador en [http://localhost:8080](http://localhost:8080).
Deberías ver la página de bienvenida del módulo `Demo` servida por **Alxarafe**.

## Flujo de Trabajo

1.  Realiza cambios en los archivos del framework en `src/` (ej. `src/Core/Base/Controller.php`).
2.  Refresca el navegador en `localhost:8080`.
3.  ¡Los cambios se reflejan instantáneamente! No es necesario hacer `composer update`.

### Añadir nuevos módulos de prueba

Si necesitas probar una funcionalidad específica, puedes añadir controladores y vistas en `skeleton/Modules/Demo/`.

## Próximos Pasos

*   [Containerización con Docker](../docker/README.md) (Pendiente)

## Mantenimiento frontend y riesgo residual (ALX-DEPS-001)

La revisión del 29-11-2026 comparó los JSON completos de `npm audit --json` de
`origin/main` sin cambios (`9bdfeb298e7afb019f5649449bd1f578552529d8`) y del
lockfile consolidado, instalados con `npm ci` en Docker (Node 20.20.2 y npm
10.8.2). Los manifiestos y el lockfile de la base se copiaron sin alterarlos.

| Resultado | Base | Consolidación |
| --- | ---: | ---: |
| Paquetes afectados | 13 | 2 |
| Hallazgos altos / moderados por paquete | 10 / 3 | 1 / 1 |
| Advisories subyacentes distintos | 38 | 8 |
| Advisories nuevos | — | 0 |

Se eliminaron treinta advisories. Las dos entradas completas restantes, con
severidad, rangos, nodos de dependencias y metadatos de sus avisos, coinciden con
la base. Ambas auditorías completas terminan con código 1: los avisos no se
ocultan ni desactivan. `npm audit --omit=dev` termina con 0, pero no sustituye la
auditoría completa ni demuestra que las herramientas de desarrollo sean seguras.

Todos los avisos pendientes siguen la ruta de desarrollo
`alxarafe -> vitepress@1.6.4 -> vite@5.4.21`. VitePress aparece además como un
hallazgo moderado indirecto, no como un noveno advisory. Los rangos de la tabla
son los de Vite que npm atribuye a esta rama instalada; los enlaces originales
incluyen otras ramas mayores afectadas.

| Advisory | Severidad | Rango de Vite afectado | Exposición real y contención |
| --- | --- | --- | --- |
| [GHSA-4w7w-66w2-5vf9](https://github.com/advisories/GHSA-4w7w-66w2-5vf9) | Moderada | `<=6.4.1` | Un servidor de desarrollo accesible por red puede revelar archivos `.map` externos predecibles. Los workflows de producción no arrancan Vite y el comando local de desarrollo de documentación escucha en loopback. |
| [GHSA-v6wh-96g9-6wx3](https://github.com/advisories/GHSA-v6wh-96g9-6wx3) | Moderada | `<=6.4.2` | Rutas UNC enviadas al middleware del editor pueden filtrar credenciales NTLMv2 en Windows, incluso desde una web maliciosa. Los builds Linux y el alojamiento estático no ofrecen ese endpoint; loopback no elimina por sí solo el riesgo para desarrolladores Windows. |
| [GHSA-698v-4r3x-3vcv](https://github.com/advisories/GHSA-698v-4r3x-3vcv) | Moderada | `<=6.4.3` | El escape de comandos del editor en Windows puede permitir ejecución con nombres maliciosos y variables de entorno o flujos alternativos controlados. El despliegue de producción no ejecuta ese middleware. |
| [GHSA-r825-w8mm-5pxw](https://github.com/advisories/GHSA-r825-w8mm-5pxw) | Moderada | `<=6.4.3` | Ciertas entradas del sistema de archivos pueden interpretarse como opciones de algunos editores, incluidos casos WSL. Afecta a la integración del editor en desarrollo, no al servicio de archivos compilados. |
| [GHSA-587h-7wmj-h5pm](https://github.com/advisories/GHSA-587h-7wmj-h5pm) | Alta | `<=6.4.3` | Un bypass de la comprobación de rutas en Windows permite combinarse con el fallo de escape para inyectar comandos sin crear el nombre de archivo. Los workflows revisados no despliegan ese runtime. |
| [GHSA-9jrq-w75r-8gcw](https://github.com/advisories/GHSA-9jrq-w75r-8gcw) | Baja | `<=6.4.3` | Requiere una transformación HTML del servidor de desarrollo con URL de petición sin modificar, módulos inline y capacidades sensibles del cliente. El repositorio no configura middleware Vite propio ni despliega un runtime Vite. |
| [GHSA-rq7h-c2jc-7f22](https://github.com/advisories/GHSA-rq7h-c2jc-7f22) | Moderada | `<=6.4.3` | En sistemas distintos de Windows, ciertas importaciones permiten revelar archivos del host mediante un servidor expuesto. No exponerlo ni usar importaciones no confiables; producción sirve archivos generados. |
| [GHSA-fx2h-pf6j-xcff](https://github.com/advisories/GHSA-fx2h-pf6j-xcff) | Moderada | `<=6.4.2` | Rutas alternativas Windows/NTFS pueden saltarse restricciones de archivos en un servidor expuesto. El alojamiento estático de producción carece de ese middleware. |

### Límite del despliegue y mitigaciones operativas

- `npm run dev` es un **build Webpack que termina**, pese a su nombre. El
  workflow de aplicación lo ejecuta tras `npm ci`, publica CSS/JS bajo
  `public_html` y despliega la aplicación PHP. Excluye `node_modules` de la
  subida. No ejecuta remotamente `docs:dev`, `docs:preview`, `vite` ni un servidor
  Node persistente.
- El workflow de documentación sube solamente `doc/.vitepress/dist/` y publica
  por FTP su HTML/CSS/JS. El SSR Vue del build no implica un servidor SSR o Vite
  en producción. Pages también publica un artefacto estático.
- El servicio Node de desarrollo Docker usa el watcher de Webpack sin publicar
  puertos. Nginx envía PHP a FPM y no tiene proxy a Vite ni a sus puertos
  habituales. Son comprobaciones del repositorio y su configuración, no una
  inspección de procesos o firewall del Hostinger real.
- `docs:dev` escucha explícitamente en `127.0.0.1`. No cambiarlo por una interfaz
  pública, publicar su puerto Docker, añadirle un proxy ni usarlo en producción.
  El preview de VitePress 1.6.4 sirve archivos estáticos, no ejecuta el servidor
  de desarrollo Vite; su implementación ignora `--host` y escucha en todas las
  interfaces. Usar `docs:preview` solo en un entorno aislado sin puertos publicados
  o con controles de red explícitos. No usar preview para alojar producción.
- Usar fuentes confiables y entornos aislados sin secretos de producción; no
  navegar por sitios no confiables mientras el servidor esté activo y detenerlo
  al terminar. Los ataques al editor de Windows pueden seguir siendo relevantes
  en loopback. Estas medidas contienen la exposición, no parchean la dependencia.

### Actualización futura y validación reproducible

VitePress 1.6.4 exige Vite `^5.4.14`; Vite 5.4.21 no tiene una corrección de estos
avisos dentro de su versión mayor. Hace falta una actualización compatible de
VitePress/Vite en una tarea separada. Los avisos enumerados se corrigen en Vite
6.4.4 o ramas posteriores parcheadas: es el mínimo histórico para esos hallazgos,
no una recomendación de adoptar una rama sin soporte. Elegir una combinación
parcheada y mantenida y validar Vue/plugins, SSR, hidratación y ambos idiomas.
Un override del paquete independiente `launch-editor` no repara la copia
integrada en Vite 5.

Mantener Vue y su renderer alineados, conservar el lockfile npm y usar `npm ci`
en despliegues. VitePress y Vue tienen versiones explícitas en lugar de `latest`;
Immutable tiene un rango acotado de versión mayor con mínimo parcheado. Validar
la auditoría completa, builds frontend/documentación, controles PHP y regresiones
de temas y navegación en navegador. No filtrar silenciosamente los hallazgos ni
usar `npm audit fix --force` para eludir el alcance de mantenimiento.
