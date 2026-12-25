# 0004. Conexión de la IA

**Estado:** aceptada, 25 de diciembre de 2026

## Contexto

Conectar Claude o ChatGPT debe ser pegar un enlace y pulsar un botón. ChatGPT exige OAuth 2.1 y no acepta claves propias. WordPress tiene un conector oficial, el MCP Adapter, que resuelve el transporte pero no trae OAuth.

## Opciones

| Opción | A favor | En contra |
|---|---|---|
| **A. MCP Adapter oficial más OAuth propio** | Sirve para Claude y ChatGPT. Sin servidores nuestros | La autorización es una pieza delicada y exige muchas pruebas |
| B. MCP Adapter con contraseñas de aplicación | Mucho más simple | Deja fuera a ChatGPT |
| C. Pasarela externa | La seguridad la lleva un tercero | Costo, dependencia y datos pasando por otro servidor |

## Decisión

Opción A.

- **El MCP Adapter se instala como plugin aparte,** no dentro del nuestro. WordPress desaconseja empaquetarlo y anuncia que quitará esa forma de uso. El botón "Conectar IA" lo instala con permiso del administrador.
- **OAuth con `league/oauth2-server`,** una librería mantenida, en lugar de programar el protocolo a mano.
- Encima de la librería se agrega lo que pide MCP y ella no trae: documentos de descubrimiento, registro de clientes, y comprobar que el token se emitió para este sitio.
- Solo se acepta PKCE con S256.
- **Los tokens son opacos,** no JWT: el sitio los busca en su base de datos, donde solo está su huella. Así, revocar una conexión tiene efecto inmediato. Duran una hora y se renuevan con otro token que cambia en cada uso.
- Si el token de renovación se repite, la conexión se anula, porque puede ser un robo. Hay 30 segundos de margen, para que un fallo de red no desconecte a nadie.
- Las contraseñas de aplicación siguen disponibles para herramientas locales como Claude Code, con los mismos permisos y escudos.

## Consecuencias

- Los sitios en `localhost` no pueden usar los conectores web de Claude y ChatGPT, solo herramientas locales.
- Algunos hostings eliminan la cabecera de autorización o bloquean rutas `.well-known`. El plugin lo comprueba y explica cómo corregirlo.
- El MCP Adapter está en versión 0.x y puede cambiar. Todo el contacto con él queda en una sola clase.
- Las librerías se incluyen con un prefijo propio para no chocar con las de otros plugins.

## Fuentes

- [Migración del MCP Adapter a plugin aparte](https://github.com/WordPress/mcp-adapter/blob/trunk/docs/migration/v0.7.0.md)
- [Autorización en la especificación MCP](https://modelcontextprotocol.io/specification/latest/basic/authorization)
- [Autenticación MCP en ChatGPT](https://developers.openai.com/apps-sdk/build/auth)
- [Conectores personalizados en Claude](https://support.claude.com/en/articles/11175166-get-started-with-custom-connectors-using-remote-mcp)
