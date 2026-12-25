# 0003. Editor en React propio

**Estado:** aceptada, 25 de diciembre de 2026

## Contexto

La interfaz del editor es la pieza de JavaScript más grande del proyecto. Tiene que durar años y poder recibir colaboradores.

## Opciones

| Opción | A favor | En contra |
|---|---|---|
| **A. React con TypeScript dentro del plugin** | No depende de la versión de WordPress. Es lo que más gente sabe usar | El editor pesa algo más. El sitio público, no |
| B. React y componentes de WordPress | Menos peso y aspecto nativo | Expuesto a sus cambios: paso a React 19 y componentes que se retiran en la 7.4 |
| C. Svelte | Editor más ligero | Menos colaboradores posibles en el mundo WordPress |

## Decisión

Opción A. El editor es una aplicación aparte, en su propia pantalla, con su copia de React.

## Consecuencias

- WordPress aplazó React 19 porque rompía plugins. Ese cambio no nos afecta.
- Nada de React llega al visitante del sitio.
- La galería de medios sí se reutiliza de WordPress, porque la gente ya la conoce.
- Quien abra una página nuestra en el editor de bloques verá un aviso y un botón para abrirla en el constructor. El contenido no se altera.

## Fuentes

- [React 19 aplazado más allá de WordPress 7.1](https://make.wordpress.org/core/2026/07/24/react-19-punted-beyond-wordpress-7-1-experiment-in-gutenberg/)
- [Guía de WordPress 7.2](https://make.wordpress.org/core/2026/11/20/wordpress-7-2-field-guide/)
