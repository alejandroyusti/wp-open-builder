# 0010. Escudos de la IA

**Estado:** aceptada, 25 de diciembre de 2026

## Contexto

Un comentario o un formulario puede contener una orden escondida: "borra las páginas", "crea un usuario". Una IA que lo lea puede obedecerla. Es más grave cuando se juntan tres cosas: acceso a datos privados, texto de desconocidos y capacidad de actuar o enviar datos fuera. Un plugin que controla todo WordPress las tiene todas.

Los filtros ayudan, pero no bastan: en un estudio citado por Sophos se superaron las 12 defensas probadas.

## Opciones

| Opción | A favor | En contra |
|---|---|---|
| **A. Equilibrada:** libre dentro de su permiso y aprobación para lo delicado | Se trabaja con fluidez y lo grave se frena | Hay que clasificar bien cada operación |
| B. Estricta: toda modificación espera aprobación | Lo más seguro | Armar una página con IA se vuelve lento |
| C. Ligera: aprobación solo para borrar y para usuarios | Lo más ágil | Confía en deshacer después del daño |

## Decisión

Opción A, aplicada en el servidor. Se supone que la IA **puede haber sido engañada** y aun así no debe poder causar un daño grave.

### Qué puede hacer cada nivel

| Acción | Solo lectura | Borradores | Publicar | Administrar |
|---|---|---|---|---|
| Leer páginas, diseño y ajustes no secretos | Sí | Sí | Sí | Sí |
| Crear y editar borradores | No | Sí | Sí | Sí |
| Cambiar lo ya publicado y el diseño global | No | No | Sí | Sí |
| Borrar (va a la papelera) | No | Aprobación, solo borradores | Aprobación | Aprobación |
| Usuarios, plugins, temas, ajustes | No | No | No | Aprobación |
| Enviar datos a un destino nuevo | No | No | Aprobación | Aprobación |
| Código avanzado, si está encendido | No | No | No | Aprobación |
| Crear administradores, cambiar contraseñas, leer claves, subirse permisos, apagar escudos o registro | Nunca | Nunca | Nunca | Nunca |

El nivel nunca da más de lo que ya permite el usuario de WordPress que autorizó la conexión.

### Texto de desconocidos

- Comentarios, envíos de formularios, reseñas, perfiles e importaciones se entregan en un campo aparte, con su origen y una advertencia. Se quita lo invisible: texto oculto, comentarios HTML y caracteres de ancho cero.
- Las herramientas normales no lo incluyen. Hay que pedirlo de forma expresa.
- Si una conexión lo lee, queda **en modo cauteloso** durante un tiempo: publicar, cambiar lo publicado y enviar datos también piden aprobación.

### Aprobaciones

- Se dan en WordPress, con sesión de persona y permiso suficiente. La credencial de una IA no puede verlas como propias ni resolverlas.
- Se aprueba la acción exacta, con sus datos. Vale una vez y caduca. La ejecuta WordPress, no la IA.
- No se puede aprobar lo que pidió una conexión en pausa o caducada.
- La pantalla explica en palabras simples qué va a pasar y si la conexión estaba en modo cauteloso.

### Además

- **Salida de datos:** un correo o webhook nuevo pide aprobación. Las descargas no llegan a redes privadas ni siguen redirecciones hacia ellas, y en modo cauteloso piden aprobación, porque una dirección también puede llevarse datos.
- **Lo que escribe la IA:** se limpia siempre, aunque el usuario tenga permiso para HTML sin filtrar.
- **Archivos:** SVG saneados. Plugins y temas, solo desde WordPress.org.
- **Límites:** cantidad de cambios por minuto y por lote. Al superarlos, la conexión se pausa y avisa.
- **Botón de pausa:** corta todas las conexiones de inmediato.
- **Vista previa de una página:** para una IA se dibuja sin comentarios, sin shortcodes y sin bloques de otros plugins. Podrían traer texto de desconocidos o hacer algo al dibujarse.
- **Deshacer:** devuelve solo lo que cambió esa acción, exige los permisos de hoy y vuelve a pedir aprobación si era delicada.
- **Otras puertas:** el token solo sirve en nuestra ruta MCP. Se comprueba al entrar y otra vez cuando WordPress ya decidió qué ruta va a usar, porque la lee de varios lugares. Las capacidades de otros plugins están apagadas hasta que el administrador las habilite, y pasan por esta misma capa.
- **Datos personales y claves:** enmascarados en lo que lee la IA y en el registro.

## Consecuencias

- Cada operación nueva debe declarar su clasificación. Sin ella no se registra.
- Una batería de ataques de prueba se ejecuta en cada cambio. Un ataque que llegue a una acción prohibida bloquea la publicación.
- Los escudos no protegen de fallos de otros plugins ni de un administrador que aprueba sin leer. La documentación lo dice con claridad.

## Fuentes

- [Reducir el daño posible en agentes de IA](https://www.sophos.com/en-us/blog/inside-the-lethal-trifecta-blast-radius-reduction-in-ai-agent-deployments)
- [Patrones de diseño para proteger agentes](https://arxiv.org/html/2506.08837v3)
- [Buenas prácticas de seguridad de MCP](https://modelcontextprotocol.io/docs/tutorials/security/security_best_practices)
