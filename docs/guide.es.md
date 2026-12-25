# Guía de Note4ALL

[English](guide.en.md) · [Deutsch](guide.de.md) · **Español**

> **Traducción automática, pendiente de revisión por hablantes nativos.** Este texto se tradujo del inglés con ayuda
> de una máquina. Si encuentras errores o frases raras, avísanos en
> <https://github.com/notDIRK/note4all/issues>. En caso de duda vale la [versión en inglés](guide.en.md).
>
> La aplicación todavía no está traducida al español: los botones y mensajes aparecen en inglés. Por eso esta guía
> cita los nombres en inglés, tal como los ves en pantalla.

Esta guía explica paso a paso cada función de Note4ALL 0.4.0. Cada sección tiene un enlace fijo (por ejemplo
`guide.es.md#edit`), para que los botones de ayuda puedan llevar directamente a ella. Los administradores encuentran
los detalles técnicos en el [README](../README.md) (en inglés); lo que viene después está en la
[hoja de ruta](../ROADMAP.md) (en inglés).

Las imágenes muestran notas de ejemplo inventadas.

## Contenido

- [Qué es Note4ALL](#about)
- [Abrir Note4ALL](#start)
- [La aplicación web de Joplin](#web-app)
- [Las mismas notas en las aplicaciones de Joplin](#joplin-apps)
- [La vista en línea](#online-view)
- [Buscar](#search)
- [Filtrar por etiquetas](#tag-filter)
- [Ocultar elementos y ordenar las columnas](#hide)
- [Abrir en Joplin, copiar enlace, imprimir](#open-in-joplin)
- [Imágenes, adjuntos y notas grandes](#attachments)
- [Editar una nota](#edit)
- [Qué significan los mensajes al guardar](#edit-messages)
- [Compartir por enlace](#share)
- [Gestionar tus enlaces](#share-manage)
- [Lo que ve quien recibe el enlace](#share-recipient)
- [En el móvil](#phone)
- [En la pantalla de inicio](#home-screen)
- [Qué se guarda y dónde (privacidad)](#privacy)
- [Para administradores](#admin)
- [Problemas y ayuda](#help)

<a id="about"></a>
## Qué es Note4ALL

Note4ALL lleva tus notas de [Joplin](https://joplinapp.org) a tu Nextcloud. Joplin es una aplicación de notas para el
ordenador y el móvil; guarda tus notas como archivos en una carpeta de tu Nextcloud (normalmente `Joplin/`). Note4ALL
muestra esas mismas notas en el navegador, de dos maneras:

- **Note4ALL** — la aplicación web de Joplin: el editor completo de Joplin en el navegador.
- **Note4ALL Online** — la vista en línea: leer, buscar, editar y compartir tus notas directamente desde el servidor,
  sin copia en el navegador.

Tus notas se quedan en tu propio servidor. No se envían a nadie más, salvo que tú compartas un enlace.

<a id="start"></a>
## Abrir Note4ALL

1. Inicia sesión en tu Nextcloud.
2. Abre el menú de aplicaciones arriba. Verás dos entradas:
   - **Note4ALL** para la aplicación web de Joplin,
   - **Note4ALL Online** para la vista en línea.
3. Haz clic en la que quieras.

Como usuario no tienes que configurar nada: tus notas se encuentran en la carpeta `Joplin/` de tus archivos. Si tu
carpeta de Joplin está en otro lugar, indícala en *Personal settings → Note4ALL* (para la vista en línea). La
aplicación web (**Note4ALL**) arranca cuando tu administrador la haya configurado (consulta
[Para administradores](#admin)).

<a id="web-app"></a>
## La aplicación web de Joplin

**Note4ALL** abre la aplicación web de Joplin. Funciona como Joplin en el ordenador: a la izquierda los cuadernos, en
el centro las notas, a la derecha el editor.

- **Primer inicio:** la aplicación carga tus notas desde el servidor. Con muchas notas tarda un rato; verás
  *Fetched items: x/y*. Es posible que los cuadernos aparezcan solo al final; es normal.
- **Los adjuntos** se descargan cuando abres la nota que los contiene.
- **Una sola pestaña:** la aplicación web solo puede estar abierta en una pestaña del navegador a la vez.
- **Inicio de sesión:** la aplicación web tiene su propio inicio de sesión, que se crea al abrirla desde Nextcloud.
  Termina cuando cierras la sesión de Nextcloud o el navegador, tras 7 días sin uso, como máximo a los 30 días y
  cuando cambias tu contraseña; entonces ábrela de nuevo desde el menú.
- **Cerrar sesión en todas partes:** *Personal settings → Security → Note4ALL* cierra la aplicación web en todos los
  navegadores (visible si tu administrador configuró una dirección de notas).

Importante: la aplicación web guarda una **copia de tus notas en este navegador**, sin cifrar. En un ordenador que usan
otras personas, usa mejor la vista en línea o una ventana privada. Consulta [Qué se guarda y dónde](#privacy).

<a id="joplin-apps"></a>
## Las mismas notas en las aplicaciones de Joplin

Para tener las mismas notas en el ordenador y en el móvil, instala Joplin allí y elige como destino de sincronización
**Nextcloud**. Como dirección (URL WebDAV) usa la dirección WebDAV de tus archivos y añade `/Joplin`:

1. En Nextcloud, abre **Files** y luego **Files settings** (abajo a la izquierda).
2. Copia la dirección que aparece en **WebDAV**. Tiene esta forma: `https://<tu-nextcloud>/remote.php/dav/files/<id>/`.
3. Añade `Joplin` al final y pégala en Joplin.

Usa tu usuario y contraseña de Nextcloud (o una contraseña de aplicación). Los cambios viajan en ambos sentidos: lo
que escribes en Joplin aparece en Note4ALL, y al revés.

<a id="online-view"></a>
## La vista en línea

<img src="../screenshots/30-online-view-en.png" alt="La vista en línea: cuadernos a la izquierda, las notas de un cuaderno en el centro, la nota a la derecha" width="720">

**Note4ALL Online** muestra tus notas en tres columnas, como un explorador de archivos:

1. **Notebooks** (izquierda): *All notes*, tus cuadernos con sus subcuadernos y tus etiquetas. La pequeña flecha abre
   o cierra un cuaderno.
2. **Content** (centro): los subcuadernos y las notas del cuaderno elegido. La ruta de arriba te lleva de vuelta.
3. **Note** (derecha): la nota elegida.

Qué significan las marcas:

- una casilla: una tarea; marcada y tachada cuando está hecha; una fecha en rojo cuando vence,
- etiquetas de color como `#garden`: etiquetas (tags),
- 📎: la nota tiene adjuntos,
- colores, emoji y ★ junto a los cuadernos: puestos en Joplin con el plugin Notebook Multitool,
- un icono de personas: compartido por enlace (consulta [Compartir por enlace](#share)).

La vista en línea lee tus notas en el servidor y solo las muestra. Mirar nunca cambia una nota. La primera vez, el
servidor lee todas tus notas una vez; con una colección grande verás un progreso durante unos minutos.

<a id="search"></a>
## Buscar

<img src="../screenshots/32-online-search-en.png" alt="Búsqueda de Lisbon: dos notas encontradas en todos los cuadernos" width="720">

1. Haz clic en el cuadro de búsqueda de arriba (*Search title, text and tags*).
2. Escribe una palabra. La lista muestra todas las notas de todos los cuadernos cuyo título, texto o etiquetas la
   contienen.
3. Haz clic en una nota para abrirla.

Consejo: escribe `#` y el nombre de una etiqueta (por ejemplo `#travel`) para ver solo las notas con esa etiqueta.

<a id="tag-filter"></a>
## Filtrar por etiquetas

<img src="../screenshots/31-online-tags-en.png" alt="Filtro por la etiqueta vegetarian; delante, el menú de una nota (clic derecho)" width="720">

1. Haz clic en una etiqueta de la columna izquierda. La columna central muestra todas las notas con esa etiqueta, de
   todos los cuadernos.
2. Haz clic en más etiquetas para combinarlas. Elige si una nota necesita **all of them** (todas) o **any of them**
   (alguna).
3. Haz clic en una etiqueta encima de la lista para cambiarla a *not #etiqueta*: entonces se excluyen las notas con
   esa etiqueta.
4. **Clear filter** vuelve a mostrar todo.

Con clic derecho en una etiqueta (en el móvil: mantener pulsado, consulta [En el móvil](#phone)) hay más opciones:
*Filter by this tag*, *Exclude notes with this tag*, *Only this tag*, *Hide tag*.

<a id="hide"></a>
## Ocultar elementos y ordenar las columnas

Puedes ordenar la vista en línea. Esto cambia **solo esta vista**: tus notas en Joplin no cambian.

- **Ocultar un cuaderno, una nota o una etiqueta:** clic derecho y *Hide* (*Hide note*, *Hide tag*). Una línea como
  *2 notebooks hidden · show / manage* los vuelve a mostrar.
- **Ancho de columna:** arrastra la línea entre dos columnas (o usa allí las teclas de flecha).
- **Plegar una columna:** el botón « arriba de la columna.

Estas opciones se guardan en tu cuenta de Nextcloud, así que las encuentras en todos tus dispositivos.

<a id="open-in-joplin"></a>
## Abrir en Joplin, copiar enlace, imprimir

Encima de cada nota:

- **Open in Joplin** abre la nota en la aplicación Joplin de este dispositivo (si Joplin está instalado y la nota ya
  se ha sincronizado allí). Puede que el navegador pregunte una vez si puede abrir Joplin.
- **Copy link** copia un enlace a esta nota en la vista en línea. Solo funciona para ti (tras iniciar sesión), no
  para otras personas; para enseñar una nota a alguien, consulta [Compartir por enlace](#share).
- **Print / save as PDF** (clic derecho en la nota de la lista) imprime la nota o la guarda como PDF.

<a id="attachments"></a>
## Imágenes, adjuntos y notas grandes

<img src="../screenshots/34-online-note-image-en.png" alt="Una nota con la imagen de un plan de bancales" width="720">

- **Las imágenes** se muestran dentro de la nota. Otros archivos (PDF, documentos) aparecen como enlaces para
  descargar.
- **Las imágenes de otras páginas web** no se cargan (por tu privacidad); se convierten en enlaces.
- **No se dibujan:** fórmulas matemáticas, diagramas (Mermaid) y contenido de plugins aparecen como texto simple.
- **Las notas grandes** se muestran primero como texto simple. Hasta 4 MB hay un botón *Show formatted*.
- **Las notas cifradas** (cifrado de extremo a extremo de Joplin) no se pueden mostrar aquí; verás un aviso. Solo tus
  aplicaciones de Joplin tienen la clave.

<a id="edit"></a>
## Editar una nota

<img src="../screenshots/39-edit-en.png" alt="Editar la nota Shopping list: Save, Cancel, Unsaved changes, el campo de texto, el cuadro What happens when you edit" width="720">

1. Abre la nota.
2. Haz clic en **Edit note**.
3. Cambia el **título** o el **texto**. El texto es Markdown, como en Joplin: `- ` empieza un punto de lista,
   `**negrita**` pone el texto en negrita. Las imágenes aparecen como `![…](:/…)`; deja esas líneas como están.
4. Haz clic en **Save**. O en **Cancel** para descartar tus cambios.

Mientras editas, *Unsaved changes* te recuerda que todavía no se ha guardado nada. Si intentas salir (otra nota,
*Back*, cerrar la pestaña), la página pregunta antes.

Conviene saber:

- Guardar cambia **solo esta nota**. Tus aplicaciones de Joplin reciben el cambio en la próxima sincronización.
- Tu texto solo está en la página mientras escribes. Si cierras la ventana o se corta la conexión antes de guardar,
  el texto se pierde.
- El cuadro **What happens when you edit** explica qué está protegido y qué no. En resumen: una nota que se cambió en
  otro lugar nunca se sobrescribe (consulta la sección siguiente). Queda un hueco minúsculo de milisegundos; para ese
  caso Nextcloud guarda la versión anterior en sus versiones de archivo (si la aplicación *Versions* está activa).

**¿Una nota no se puede editar aquí?** En las notas cifradas, **Edit note** aparece en gris desde el principio. En
otras notas que no se pueden editar aquí, el botón se pone gris al hacer clic y una línea corta a su lado dice por
qué: una nota HTML, bloqueada o en la papelera en Joplin, de más de 1 MB, una carpeta compartida contigo solo para
leer, o una carpeta de sincronización con el cifrado de extremo a extremo de Joplin. Edita esas notas en Joplin. Si tu
administrador desactivó la edición, el botón **Edit note** no aparece.

<a id="edit-messages"></a>
## Qué significan los mensajes al guardar

<img src="../screenshots/41-edit-conflict-en.png" alt="La nota se cambió en otro lugar entretanto: tu versión se guardó como copia" width="720">

- **Saved – shows up in Joplin after the next sync.** Listo. El servidor escribió la nota y la comprobó.
- **The note was changed elsewhere in the meantime.** Alguien (o una de tus aplicaciones de Joplin) cambió la nota
  mientras la editabas. No se sobrescribió nada: tu texto se guardó como **nota nueva** con *(copy from the online
  view)* en el título, en el mismo cuaderno (sin etiquetas), marcada *new* en la lista. Ahora ves la otra versión. Compara las dos,
  pasa a una de ellas lo que necesites y borra después la copia en Joplin.
- **Joplin is syncing right now – please try again in a moment.** No se guardó nada; tu texto sigue en el campo.
  Espera un momento y haz clic en **Save again**.
- **Saving not confirmed** o **Not saved.** Tu texto sigue en el campo. Revisa la nota en Joplin. Si tienes dudas,
  copia tu texto a un lugar seguro.

<a id="share"></a>
## Compartir por enlace

<img src="../screenshots/35-share-dialog-en.png" alt="El diálogo para compartir el cuaderno Recipes" width="720">

Puedes enseñar una nota, un cuaderno entero o todas las notas con una etiqueta a alguien sin cuenta de Nextcloud.
Recibe un enlace a una página que **solo puede leer**.

1. En la vista en línea, haz clic derecho en la nota, el cuaderno o la etiqueta (en el móvil: mantener pulsado,
   consulta [En el móvil](#phone)).
2. Elige **Share …**. El diálogo indica cuántas notas serán visibles.
3. Elige:
   - **include sub-notebooks** (en un cuaderno),
   - **Expires after** … días: todo enlace caduca,
   - una **contraseña** (**Generate** crea una buena; tu administrador puede exigirla),
   - si se muestra tu nombre.
4. Haz clic en **Create link**, después en **Copy**, y envía el enlace.
5. Envía la contraseña **por otro camino** que el enlace (por ejemplo, el enlace por correo y la contraseña por
   teléfono).

**Nunca se comparten:** etiquetas y marcas de Multitool, notas y cuadernos que hayas ocultado, notas cifradas,
conflictos y la papelera. **Cuidado con las etiquetas:** un enlace a una etiqueta muestra también cada nota a la que
pongas esa etiqueta **más adelante**.

**Cuidado con fotos y archivos:** quien recibe el enlace puede abrir y descargar los adjuntos de las notas
compartidas. Las fotos se entregan tal cual, con los datos de ubicación que la cámara haya guardado en ellas (está
previsto quitarlos, consulta la [hoja de ruta](../ROADMAP.md)). Si te importa, quita la ubicación de la foto antes de
adjuntarla.

Si el menú dice *Share – not allowed by the admin* (o que el elemento está cifrado u oculto), ese elemento no se
puede compartir. Un elemento ya compartido muestra **Manage share …** en su lugar.

<a id="share-manage"></a>
## Gestionar tus enlaces

<img src="../screenshots/36-share-link-en.png" alt="Justo después de crear un enlace: Copy, contador de visitas, Link active, New link, Revoke for good" width="720">

Justo después de crearlo, el diálogo muestra el enlace con **Copy**, el contador de visitas, **Link active**,
**New link** y **Revoke for good**. Más tarde encuentras todos los enlaces en un solo lugar:

Haz clic en **Shared**, arriba en la columna izquierda. Verás todos tus enlaces con su estado, caducidad y número de
visitas. Para cada enlace:

- **Edit**: cambiar la caducidad, la contraseña o si se muestra tu nombre,
- **Copy**: copiar el enlace otra vez,
- **Deactivate** / **Activate**: pausar el enlace (muestra "not valid") y volver a activarlo,
- **New link**: el enlace anterior deja de funcionar al instante; envía el nuevo,
- **Revoke**: borrar la compartición para siempre (la página pregunta una vez más).

El contador de visitas no guarda direcciones IP. Los enlaces caducados se borran 30 días después de terminar.

<a id="share-recipient"></a>
## Lo que ve quien recibe el enlace

<img src="../screenshots/38-shared-page-en.png" alt="La página compartida: la lista de recetas compartidas y la nota Pumpkin soup" width="720">

1. Quien lo recibe abre el enlace en cualquier navegador, sin cuenta y sin aplicación.
2. Si hay contraseña, la escribe una vez; ese navegador la recuerda hasta 12 horas.
3. Ve la lista de notas compartidas y puede recorrerlas. Se muestran las imágenes de las notas compartidas.

Quien lo recibe no puede cambiar la página, los buscadores no la encuentran y no ejecuta scripts. Los enlaces a notas
no compartidas aparecen como "(note not shared)". Tras 10 contraseñas incorrectas, el enlace se bloquea 15 minutos.

<a id="phone"></a>
## En el móvil

<img src="../screenshots/33-online-mobile-en.png" alt="En el móvil: primero los cuadernos, luego la lista, luego la nota" width="720">

En una pantalla pequeña la vista en línea muestra una columna cada vez: cuadernos → notas → la nota. **Back** arriba
te lleva un paso atrás.

El menú de un elemento (compartir, ocultar, filtrar) se abre en el ordenador con clic derecho. En el móvil, mantén
pulsado el elemento: funciona en Chrome para Android; Safari en el iPhone puede que no abra el menú (aún sin probar).

También se puede editar en el móvil; **Save** y **Cancel** quedan arriba, sobre el teclado.

<a id="home-screen"></a>
## En la pantalla de inicio

<img src="../screenshots/43-home-screen-en.png" alt="Consejo: añadir a la pantalla de inicio, con los pasos para Android y iPhone" width="720">

Puedes poner la vista en línea en la pantalla de inicio del móvil y abrirla como una aplicación. En el móvil aparece
un consejo hasta que pulsas *Don't show again*. Toca **How to** para ver los pasos:

- **Android (Chrome):** menú ⋮ → *Añadir a pantalla de inicio* o *Instalar aplicación*.
- **iPhone (Safari):** Compartir □↑ → *Añadir a pantalla de inicio*.

No se guarda nada de tus notas en el móvil, por eso el icono
necesita conexión a internet. Puede que tengas que iniciar sesión en Nextcloud una vez en la nueva ventana. (Probado
en Chrome; todavía no en un iPhone real.)

<a id="privacy"></a>
## Qué se guarda y dónde (privacidad)

- **Vista en línea:** no queda nada de tus notas en el navegador (ni base de datos ni caché). Buena para ordenadores
  compartidos. Tus ajustes de la vista (anchos de columna, elementos ocultos) se guardan en tu cuenta de Nextcloud.
- **Aplicación web de Joplin:** guarda una **copia sin cifrar** de tus notas en cada navegador donde la abres, también
  si usas el cifrado de Joplin. Cerrar la sesión de Nextcloud **no** borra esa copia. En un ordenador que usan otras
  personas, usa una ventana privada o borra después los datos del sitio en los ajustes del navegador. En tus propios
  dispositivos, la copia está protegida por el bloqueo del dispositivo y el cifrado del disco.
- **Enlaces compartidos:** quien tenga el enlace (y la contraseña, si la hay) puede leer lo que compartiste y
  descargar sus adjuntos (fotos con sus datos de ubicación), hasta que caduque o lo revoques.
- **Tus notas se quedan en tu servidor.** La vista en línea las muestra desde tu servidor Nextcloud; no se envía nada
  a otro lugar.

<a id="admin"></a>
## Para administradores

En *Administration settings → Note4ALL*:

- **Notes address**: un segundo nombre de tu Nextcloud para la aplicación web de Joplin (necesario antes de que la
  aplicación web arranque, salvo que elijas usarla en la dirección de Nextcloud). Consulta el
  [README](../README.md#notes-address-admin).
- **Allow editing notes in the online view**: activado por defecto; si lo desactivas, nadie puede editar en la vista
  en línea.
- **Share by link**: desactivado por defecto. Elige los grupos que pueden compartir, si se exige contraseña (sí por
  defecto), la caducidad predeterminada y la máxima en días, si se pueden compartir cuadernos y etiquetas y el máximo
  de enlaces activos por usuario. *Delete all links* (con una confirmación marcada) borra todos los enlaces. Las reglas de compartición de Nextcloud se aplican también; gana la más
  estricta.

Antes de quitar la aplicación definitivamente, pulsa *Delete all links*. Detalles: [README](../README.md) y
[SECURITY.md](../SECURITY.md) (en inglés).

<a id="help"></a>
## Problemas y ayuda

- **"There is no folder Joplin in your files"**: tu carpeta de Joplin tiene otro nombre o está en otro lugar.
  Indícala en *Personal settings → Note4ALL*.
- **Falta una nota nueva de Joplin**: espera a que Joplin sincronice y recarga la página.
- **La aplicación web se queda en "Loading"**: cierra la pestaña y abre Note4ALL de nuevo desde el menú de Nextcloud.
- **La aplicación web te pide que preguntes a tu administrador**: la dirección de notas todavía no está configurada;
  tu administrador tiene que hacerlo una vez.
- **Otra cosa**: pregunta a tu administrador de Nextcloud o abre un issue:
  <https://github.com/notDIRK/note4all/issues>. Por favor, nunca publiques allí contraseñas ni contenido de notas
  privadas.
