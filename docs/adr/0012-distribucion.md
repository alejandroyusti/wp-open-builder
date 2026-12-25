# 0012. Distribución y repositorio

**Estado:** aceptada, 25 de diciembre de 2026

## Contexto

El plugin incluye una parte de código avanzado (JavaScript, PHP y archivos). WordPress.org no acepta plugins nuevos que permitan insertar o ejecutar código arbitrario.

## Opciones de distribución

| Opción | A favor | En contra |
|---|---|---|
| **A. Solo GitHub, un plugin completo** | Todo en un lugar, sin reglas externas | Se pierde el buscador de WordPress. Hay que resolver las actualizaciones |
| B. WordPress.org y GitHub, con el código avanzado aparte | Instalación con un clic | Dos plugins, revisión y reglas externas |
| C. Los dos sitios, sin código avanzado | Más simple y seguro | Sin JavaScript ni PHP desde el proyecto |

## Opciones del repositorio

| Opción | A favor | En contra |
|---|---|---|
| **A. Público desde el inicio** | Atrae colaboradores antes | El código a medias y sus fallos quedan a la vista |
| B. Privado hasta el lanzamiento | Nadie instala algo a medias | Sin ayuda externa |
| C. Privado con invitados | Opiniones de confianza | Hay que atenderlos |

## Decisión

Un solo plugin, distribuido solo en GitHub, con el repositorio público desde el inicio y licencia GPL v2 o posterior. La primera versión descargable es la 1.0, con la paridad completa.

## Consecuencias

- La primera línea del README avisa que está en construcción y que no se use en sitios reales.
- No se publican versiones descargables antes de la 1.0.
- Los fallos de seguridad se reciben por el canal privado de GitHub, explicado en `SECURITY.md`.
- Ningún commit lleva correos reales, claves ni datos de personas. Una revisión automática lo comprueba.
- La guía de instalación debe ser muy clara, porque no hay buscador que ayude.
- El nombre se mantiene. La regla que lo habría impedido era de WordPress.org.

## Fuentes

- [Preguntas frecuentes para desarrolladores de plugins](https://developer.wordpress.org/plugins/wordpress-org/plugin-developer-faq/)
