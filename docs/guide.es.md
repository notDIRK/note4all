# Guía de Note4ALL

[English](guide.en.md) · [Deutsch](guide.de.md) · **Español**

> **Traducción automática, pendiente de revisión por hablantes nativos.** Este texto se tradujo del inglés con ayuda
> de una máquina. Si encuentras errores o frases raras, avísanos en
> <https://github.com/notDIRK/note4all/issues>. En caso de duda vale la [versión en inglés](guide.en.md).
>
> Desde la versión 0.5.0 la aplicación también está en español (igualmente una traducción automática). Esta guía cita
> los nombres de los botones tal como aparecen en español en la pantalla. Los textos de la propia aplicación web de
> Joplin pueden seguir en inglés.

Esta guía explica paso a paso cada función de Note4ALL 0.6.0. Cada sección tiene un enlace fijo (por ejemplo
`guide.es.md#editor`), para que los botones de ayuda (i) de la aplicación lleven directamente a ella. Los
administradores encuentran los detalles técnicos en el [README](../README.md) (en inglés); lo que viene después está
en la [hoja de ruta](../ROADMAP.md) (en inglés).

Las imágenes muestran notas de ejemplo inventadas. Las capturas de pantalla están en inglés.

## Contenido

- [Qué es Note4ALL](#about)
- [Abrir Note4ALL](#start)
- [La aplicación web de Joplin](#web-app)
- [Las mismas notas en las aplicaciones de Joplin](#joplin-apps)
- [La vista en línea](#online-view)
- [Los botones de ayuda (i)](#help-icons)
- [Buscar](#search)
- [Filtrar por etiquetas](#tag-filter)
- [Editadas recientemente](#recent)
- [Enlaces entre notas](#backlinks)
- [Enlazar notas (Zettelkasten)](#link-notes)
- [La vista de red y el mapa mental](#network-view)
- [Ocultar elementos y ordenar las columnas](#hide)
- [Secciones, selección múltiple, arrastrar, ordenar](#navigation)
- [Favoritos, chinchetas, símbolos y colores](#marks)
- [Claro y oscuro](#appearance)
- [Vista: interlineado, letra, ancho](#view-settings)
- [Abrir en Joplin, copiar enlace, imprimir](#open-in-joplin)
- [Imágenes, adjuntos y notas grandes](#attachments)
- [Enlaces de mapa bajo las fotos](#map-links)
- [El menú «Más»](#more-menu)
- [Crear notas y libretas](#create)
- [Nota rápida](#quick-note)
- [Editar una nota](#edit)
- [El editor con formato](#editor)
- [La cinta de opciones](#ribbon)
- [Guardar automáticamente](#autosave)
- [Qué significan los mensajes al guardar](#edit-messages)
- [Historial de la página: versiones anteriores](#history)
- [Mover notas y libretas](#move)
- [Cambiar el nombre de una libreta](#rename)
- [Añadir y quitar etiquetas](#tags-edit)
- [Añadir imágenes y archivos](#attachments-upload)
- [La papelera](#trash)
- [Atajos de teclado](#shortcuts)
- [Compartir por enlace](#share)
- [Datos de ubicación en las páginas compartidas](#share-location)
- [Gestionar tus enlaces](#share-manage)
- [Lo que ve quien recibe el enlace](#share-recipient)
- [En el móvil](#phone)
- [En la pantalla de inicio](#home-screen)
- [Compartir con Note4ALL desde otras aplicaciones](#share-target)
- [Funciones de prueba](#test-features)
- [Qué se guarda y dónde (privacidad)](#privacy)
- [Diagnóstico para buscar errores](#diagnostics)
- [Para administradores](#admin)
- [Problemas y ayuda](#help)

<a id="about"></a>
## Qué es Note4ALL

Note4ALL lleva tus notas de [Joplin](https://joplinapp.org) a tu Nextcloud. Joplin es una aplicación de notas para el
ordenador y el móvil; guarda tus notas como archivos en una carpeta de tu Nextcloud (normalmente `Joplin/`). Note4ALL
muestra esas mismas notas en el navegador, de dos maneras:

- **Note4ALL** — la vista en línea: leer, buscar, editar, organizar y compartir tus notas directamente desde el
  servidor, sin copia en el navegador.
- **Aplicación web de Joplin** — el editor completo de Joplin en el navegador, si tu administrador la ofrece
  (desactivada mientras no la active).

Tus notas se quedan en tu propio servidor. No se envían a nadie más, salvo que tú compartas un enlace o abras un
enlace de mapa (consulta [Enlaces de mapa](#map-links)).

<a id="start"></a>
## Abrir Note4ALL

1. Inicia sesión en tu Nextcloud.
2. Abre el menú de aplicaciones arriba y haz clic en **Note4ALL**: se abre la vista en línea.
3. Si tu administrador ha activado la aplicación web de Joplin, el menú tiene una segunda entrada, **Aplicación web de Joplin**.

Como usuario no tienes que configurar nada: tus notas se encuentran en la carpeta `Joplin/` de tus archivos. Si tu
carpeta de Joplin está en otro lugar, indícala en *Ajustes personales → Note4ALL* (para la vista en línea). La
aplicación web (**Aplicación web de Joplin**) arranca cuando tu administrador la haya activado y configurado (consulta
[Para administradores](#admin)).

<a id="web-app"></a>
## La aplicación web de Joplin

**Note4ALL** abre la aplicación web de Joplin. Funciona como Joplin en el ordenador: a la izquierda las libretas, en
el centro las notas, a la derecha el editor.

- **Primer inicio:** la aplicación carga tus notas desde el servidor. Con muchas notas tarda un rato; verás
  *Fetched items: x/y*. Es posible que las libretas aparezcan solo al final; es normal.
- **Los adjuntos** se descargan cuando abres la nota que los contiene.
- **Una sola pestaña:** la aplicación web solo puede estar abierta en una pestaña del navegador a la vez.
- **Inicio de sesión:** la aplicación web tiene su propio inicio de sesión, que se crea al abrirla desde Nextcloud.
  Termina cuando cierras la sesión de Nextcloud o el navegador, tras 7 días sin uso, como máximo a los 30 días y
  cuando cambias tu contraseña; entonces ábrela de nuevo desde el menú.
- **Cerrar sesión en todas partes:** *Ajustes personales → Seguridad → Note4ALL* cierra la aplicación web en todos
  los navegadores (visible si tu administrador configuró una dirección de notas).

Importante: la aplicación web guarda una **copia de tus notas en este navegador**, sin cifrar. En un ordenador que usan
otras personas, usa mejor la vista en línea o una ventana privada. Consulta [Qué se guarda y dónde](#privacy).

<a id="joplin-apps"></a>
## Las mismas notas en las aplicaciones de Joplin

Para tener las mismas notas en el ordenador y en el móvil, instala Joplin allí y elige como destino de sincronización
**Nextcloud**. Como dirección (URL WebDAV) usa la dirección WebDAV de tus archivos y añade `/Joplin`:

1. En Nextcloud, abre **Archivos** y luego los **ajustes de Archivos** (abajo a la izquierda).
2. Copia la dirección que aparece en **WebDAV**. Tiene esta forma: `https://<tu-nextcloud>/remote.php/dav/files/<id>/`.
3. Añade `Joplin` al final y pégala en Joplin.

Usa tu usuario y contraseña de Nextcloud (o una contraseña de aplicación). Los cambios viajan en ambos sentidos: lo
que escribes en Joplin aparece en Note4ALL, y al revés. Todo lo que cambias en la vista en línea llega a tus
aplicaciones de Joplin en su próxima sincronización.

Límites que conviene conocer:

- **Joplin anterior a 2.15** no tiene papelera e ignora su campo (`deleted_time`): una nota o libreta que mueves a la
  papelera en la vista en línea sigue viéndose allí con normalidad, y un cambio hecho allí puede sacarla de nuevo de la
  papelera. Usa Joplin 2.15 o posterior en todos los dispositivos.
- **Guardar escribe el archivo de la nota en su sitio**, como hace Nextcloud para las apps (no en un archivo temporal
  que luego lo sustituye). Si el servidor se detiene justo en ese momento (corte de luz, proceso terminado), el archivo
  puede quedar incompleto; la página entonces no confirma el guardado, y las *Versiones* de Nextcloud conservan el
  estado anterior. Las notas son pequeñas: el momento dura unos milisegundos.

<a id="online-view"></a>
## La vista en línea

<img src="../screenshots/30-online-view-en.png" alt="La vista en línea: a la izquierda las libretas, en el centro las notas de una libreta, a la derecha la nota" width="720">

**Note4ALL Online** muestra tus notas en tres columnas, como un explorador de archivos:

1. **Libretas** (izquierda): *Todas las notas*, *Editadas recientemente*, *Favoritos*, *Compartido*, luego las
   secciones **Libretas**, **Referencias** (enlaces entre notas), **Etiquetas** y **Ocultas**, y abajo del todo la
   *Papelera*. Con la pequeña flecha abres o cierras una libreta. Consulta
   [Secciones, selección múltiple, arrastrar, ordenar](#navigation).
2. **Contenido** (centro): las sublibretas y notas de la libreta elegida. La ruta de arriba (por ejemplo
   *Trabajo › Proyectos › Proyecto Aurora*) te lleva de vuelta hacia arriba; el botón **⋯** a su lado abre el menú de
   esa libreta (*Acciones de la libreta*). **+ Nuevo** crea notas y libretas (consulta [Crear](#create)).
3. **Nota** (derecha): la nota elegida. Si se permite editar, se abre directamente en el [editor](#edit); si no, en
   la vista de lectura con los botones **Abrir en Joplin**, **Copiar enlace**, **Historial de la página**, **Vista**,
   **Adjunto** y **Más**. Bajo el título hay una línea gris: cuándo se cambió la nota por última vez (por ejemplo
   *hace 2 días*; al señalarla con el ratón ves la fecha completa), la ruta de su libreta (un clic abre la libreta) y
   sus etiquetas.

Qué significan las marcas:

- una casilla: una tarea; marcada y tachada cuando está hecha; una fecha en rojo cuando vence,
- etiquetas de colores como `#jardin`: etiquetas,
- 📎: la nota tiene adjuntos,
- símbolo, punto de color, ★ (favorito) y chincheta junto a libretas y notas: se ponen aquí con el botón derecho o en
  Joplin con el complemento Notebook Multitool. El símbolo es el icono propio de libreta de Joplin; color, orden y
  favorito se guardan en el formato del Multitool, la chincheta como entrada propia (`pin`) que las versiones antiguas del Multitool simplemente ignoran,
- un icono de personas: compartido por enlace (consulta [Compartir por enlace](#share)).

Mirar nunca cambia una nota; solo se escribe lo que haces a propósito (editar, crear, mover, etiquetar, adjuntar,
mover a la papelera). La primera vez, el servidor lee todas tus notas una vez; con una colección grande verás un aviso
de progreso durante unos minutos.

**Claro y oscuro:** el botón ◐ (*Apariencia*) de la cabecera de la página elige Automática, Clara u Oscura
(consulta [Claro y oscuro](#appearance)).

<img src="../screenshots/66-online-dark-en.png" alt="La vista en línea en modo oscuro" width="720">

Algunos botones solo aparecen si tu administrador permite editar en la vista en línea (consulta
[Para administradores](#admin)).

<a id="help-icons"></a>
## Los botones de ayuda (i)

<img src="../screenshots/64-help-en.png" alt="Un cuadro de ayuda abierto junto a su botón (i), con un texto breve y el enlace a la guía" width="720">

Junto a las funciones principales hay un pequeño **(i)** redondo: junto a *Guardar automáticamente*,
*Historial de la página*, *Vista*, *Más*, en la entrada *Enlaces a esta nota* (con una nota abierta) y en los diálogos para mover, cambiar el nombre,
etiquetas, adjuntos, el servicio de mapas, la papelera y compartir.

- Haz clic en él: un pequeño cuadro explica en dos o tres frases qué hace la función.
- **Más en la guía** abre la sección correspondiente de esta guía en una pestaña nueva (en el idioma de tu
  Nextcloud: español, inglés o alemán).
- **Ciérralo** con ✕, la tecla Escape o un clic fuera. Con el teclado: Tab hasta el (i) e Intro; el foco pasa al
  cuadro, Tab sigue a ✕ y al enlace.

<a id="search"></a>
## Buscar

<img src="../screenshots/32-online-search-en.png" alt="Una búsqueda en todas las libretas con dos notas encontradas" width="720">

1. Haz clic en el cuadro de búsqueda de arriba (*Buscar en título, texto, etiquetas (#tag) y enlaces (link:)*).
2. Escribe una palabra. La lista muestra todas las notas de todas las libretas cuyo título, texto o etiquetas la
   contienen.
3. Haz clic en una nota para abrirla.

Consejos:

- escribe `#` y el nombre de una etiqueta (por ejemplo `#viaje`) para ver solo las notas con esa etiqueta,
- escribe `link:` y el título de una nota entre comillas (por ejemplo `link:"Lista de la compra"`) para encontrar las
  notas que enlazan a esa nota (consulta [Enlaces entre notas](#backlinks)).

<a id="tag-filter"></a>
## Filtrar por etiquetas

<img src="../screenshots/31-online-tags-en.png" alt="Un filtro por una etiqueta; delante, el menú de una nota (clic derecho)" width="720">

1. Haz clic en una etiqueta de la columna izquierda. La columna central muestra todas las notas con esa etiqueta, de
   todas las libretas.
2. Haz clic en más etiquetas para combinarlas. Elige si una nota necesita **todas ellas** o **cualquiera de ellas**.
3. Haz clic en una etiqueta encima de la lista para cambiarla a *no #etiqueta*: entonces se excluyen las notas con
   esa etiqueta.
4. **Borrar filtro** vuelve a mostrarlo todo.

Con un clic derecho en una etiqueta (en el móvil: mantenla pulsada, consulta [En el móvil](#phone)) hay más opciones:
*Filtrar por esta etiqueta*, *Excluir las notas con esta etiqueta*, *Solo esta etiqueta*, *Ocultar etiqueta*.

<a id="recent"></a>
## Editadas recientemente

<img src="../screenshots/63-recent-en.png" alt="La lista Editadas recientemente: las notas cambiadas por última vez, la más reciente primero" width="720">

**Editadas recientemente**, arriba en la columna izquierda, muestra las notas cambiadas en los últimos 14 días, la más
reciente primero (como máximo 50). Cuentan los cambios hechos en cualquier sitio: la vista en línea, la aplicación web
y tus aplicaciones de Joplin (tras su sincronización).

<a id="backlinks"></a>
## Enlaces entre notas

<img src="../screenshots/55-backlinks-en.png" alt="Bajo una nota la lista Enlazada desde con las notas que enlazan a ella; a la izquierda la sección Referencias" width="720">

En Joplin puedes enlazar una nota con otra. La vista en línea muestra estos enlaces en ambos sentidos:

- **Enlazada desde (n)**, bajo una nota en la vista de lectura (**Más → Vista de lectura**), muestra las notas que enlazan a ella, con su libreta. Un clic la abre.
- La sección **Referencias** de la columna izquierda tiene:
  - **Enlaces a esta nota (n)**: las notas que enlazan a la nota que tienes abierta,
  - **Sin enlaces**: notas que no enlazan a ninguna otra y a las que ninguna otra enlaza.
- En la búsqueda, `link:"título"` encuentra las notas que enlazan a una nota con ese título.

**Enlazar una nota mientras editas** (editor con formato): escribe `[[`, o pulsa Ctrl+K (o el botón de enlace) y usa
**O enlazar una nota**. Escribe parte del título, elige la nota con las flechas e Intro. El editor escribe un enlace de
Joplin `[título](:/id)`, que funciona en todas las apps de Joplin y cuenta en *Enlazada desde*. Si pegas la dirección de
una nota de la vista en línea (*Copiar enlace*), también se convierte en un enlace así. O arrastra una nota de la
lista al texto (consulta [Editar una nota](#edit)).

Solo cuentan las notas que puedes ver: ni copias de conflicto, ni nada de la papelera, ni nada que hayas ocultado.

<a id="link-notes"></a>
## Enlazar notas (ejemplo: el método Zettelkasten)

Los enlaces convierten notas sueltas en una red de ideas. Una forma conocida de trabajar así es el método
**Zettelkasten** («caja de fichas»): cada nota recoge **una idea** con tus propias palabras, y la enlazas con las notas
en las que se apoya o a las que contradice. Con el tiempo te orientas siguiendo enlaces, no solo por libretas o
etiquetas.

**Un pequeño ejemplo con tres notas:**

1. *Sueño y memoria*: «Durante el sueño el cerebro ordena lo aprendido en el día». Enlaza a *Repaso espaciado*.
2. *Repaso espaciado*: «Repasar a intervalos crecientes hace que se recuerde más tiempo». Enlaza a *Plan de estudio
   para el examen*.
3. *Plan de estudio para el examen*: «Repasar cada capítulo a los 1, 3 y 7 días, nunca la noche anterior». Enlaza de
   vuelta a *Sueño y memoria*.

**Cómo se crea un enlace:** mientras editas, escribe `[[` y parte del título, elige la nota y pulsa Intro (o Ctrl+K y
*O enlazar una nota*). El editor escribe un enlace de Joplin `[título](:/id)` que funciona en todas las apps de Joplin.

**Seguir los enlaces hacia atrás:** bajo una nota, **Enlazada desde (n)** muestra las notas que enlazan a ella; en el
ejemplo, *Repaso espaciado* está enlazada desde *Sueño y memoria*. En la columna izquierda, **Enlaces a esta nota (n)** las
muestra para la nota abierta, y `link:"título"` en la búsqueda las encuentra (consulta
[Enlaces entre notas](#backlinks)).

**Encontrar notas sueltas:** **Sin enlaces**, en la sección *Referencias*, muestra las notas que no enlazan a ninguna otra
y a las que ninguna enlaza: en un Zettelkasten son las fichas que aún esperan su sitio. Abre una, piensa a qué idea
pertenece y añade un enlace.

Consejos: una idea por nota, un título que diga la idea y, junto a cada enlace, una frase que diga *por qué* está ahí.

<a id="network-view"></a>
## La vista de red y el mapa mental

<img src="../screenshots/70-network-view-en.png" alt="La vista de red: notas como puntos, enlaces como flechas, coloreadas por libreta; los vecinos de la nota señalada aparecen resaltados" width="720">

La **vista de red** muestra cómo están enlazadas tus notas. Abre una nota y elige **⋯ → Mostrar en la vista de red**
(en la vista de lectura también el botón **Vista de red** encima de la nota). Se abre en la columna derecha:

- **Alcance:** **Esta nota** (la nota y las notas enlazadas con ella), **Libreta «…»** (todas las notas de su libreta)
  o **Todas** (todas tus notas). Con *Esta nota*, **Profundidad** 1 o 2 indica a cuántos pasos de enlace se muestran
  las notas.
- Cada punto es una nota; su color es la libreta (la leyenda está abajo) y su tamaño, el número de sus enlaces. Una
  flecha va de la nota que contiene el enlace a la nota a la que enlaza.
- **Señala una nota** para resaltar sus vecinas; **haz clic** en ella para abrirla. Amplía o reduce con **+** / **−** o
  con la rueda del ratón, arrastra el fondo para moverte, **⤢** encaja todo en la vista y **✕** cierra la vista de red.
- Con el teclado: las teclas de flecha pasan de una nota a otra, Intro abre una. **Como lista** muestra las mismas
  notas como lista, por ejemplo para lectores de pantalla.

<a id="mind-map"></a>
<img src="../screenshots/71-mind-map-en.png" alt="El mapa mental: una libreta en el centro, sus sublibretas como cajas y sus notas como puntos" width="720">

El **mapa mental** muestra una libreta como árbol: la libreta en el centro, sus sublibretas como cajas y sus notas
como puntos. Haz clic en una libreta para abrirla o cerrarla, y en una nota para abrirla (teclado: teclas de flecha;
derecha e izquierda abren y cierran, Intro abre una nota). Se abre con **Mapa mental** arriba en la vista de red, o
con **Mostrar como mapa mental** en el menú de una libreta (clic derecho).

Conviene saber: la vista de red solo muestra, nunca cambia una nota. Deja fuera lo que las listas ocultan (notas y
libretas ocultas, copias de conflicto, la papelera) y las notas cifradas. Se muestran como máximo 2000 notas a la vez
(alrededor de una nota las más cercanas, si no las cambiadas más recientemente); la línea de estado lo indica cuando hay más. Junto con el
[método Zettelkasten](#link-notes) muestra dónde se agrupan tus ideas y qué notas siguen solas.

<a id="hide"></a>
## Ocultar elementos y ordenar las columnas

Puedes ordenar la vista en línea. Esto cambia **solo esta vista**: tus notas en Joplin se quedan como están.

- **Ocultar una libreta, una nota o una etiqueta:** clic derecho y *Ocultar* (*Ocultar nota*, *Ocultar etiqueta*).
  Una línea como *2 libretas ocultas · mostrar / gestionar* las recupera.
- **Ancho de columna:** arrastra la línea entre dos columnas (o usa allí las teclas de flecha).
- **Plegar una columna:** el botón « arriba en la columna.

Estas preferencias se guardan en tu cuenta de Nextcloud, así que las encuentras de nuevo en cualquier dispositivo.

<a id="navigation"></a>
## Secciones, selección múltiple, arrastrar, ordenar

<img src="../screenshots/72-navigation-en.png" alt="La columna izquierda con secciones, símbolos, puntos de color, favoritos y una chincheta; tres notas seleccionadas en la lista" width="720">

**Secciones:** la columna izquierda tiene las secciones **Libretas**, **Referencias**, **Etiquetas** y **Ocultas**.
Haz clic en el título de una sección para plegarla; arrastra la línea entre dos secciones (o usa allí las teclas de
flecha) para cambiar su altura. Los tamaños y las secciones plegadas se guardan en tu cuenta. En el móvil, las
secciones están una debajo de otra.

**Abrir y cerrar muchas a la vez:** **Desplegar toda la lista** / **Plegar toda la lista** (los botones de arriba, o
el menú de una libreta), **Desplegar todo lo de debajo** / **Plegar todo lo de debajo** para una libreta (* y − del
teclado numérico).

**Seleccionar varias:** Ctrl+clic añade una nota o una libreta a la selección, Mayús+clic selecciona un rango, Ctrl+A
selecciona todo en una columna, Mayús+teclas de flecha la amplían. Una barra muestra *n seleccionados* con
**Mover …** y **Mover a la papelera**; ambas cosas se pueden deshacer justo después. Escape borra la selección.

**Arrastrar** (en un ordenador con ratón): arrastra notas o libretas, una o varias, sobre una libreta (*dentro*) o
entre dos libretas (una línea: *colocar al lado*, en tu propio orden). La lista de notas de la libreta abierta también
es un destino. Los destinos no permitidos aparecen en gris; una libreta sobre la que mantienes el ratón se abre al
cabo de un momento, la lista se desplaza cuando te acercas a su borde, y Escape cancela. Arrastra una nota al texto de
la nota que estás editando para insertar un enlace a ella.

**Ordenar libretas:** **Orden propio** (tu propio orden: arrastrar, o *Subir* / *Bajar* con Alt+↑ / Alt+↓),
**Nombre A–Z** o **Nombre Z–A**, en el título de la sección *Libretas*, o *Ordenar sublibretas* en el menú de una
libreta. Tu propio orden es el mismo que en el complemento Notebook Multitool para Joplin.

**Menús:** un clic derecho abre el menú propio de Note4ALL en libretas, notas y etiquetas (Mayús+clic derecho abre el
menú del navegador; en los campos de texto y en el editor siempre obtienes el menú del navegador).

<a id="marks"></a>
## Favoritos, chinchetas, símbolos y colores

<img src="../screenshots/75-symbol-picker-en.png" alt="El diálogo Elegir un símbolo con un cuadro de búsqueda, grupos y el aviso Se guarda como icono de libreta de Joplin" width="720">

Haz clic derecho en una libreta o una nota:

- **Añadir a favoritos:** se marca con ★ y aparece en **Favoritos**, arriba en la columna izquierda.
- **Fijar:** se queda arriba en su lista (marcada con una chincheta), también cuando la lista está ordenada.
- **Elegir un símbolo …** (libretas): elige un emoji o búscalo (por ejemplo *casa*). Se guarda como el icono de
  libreta propio de Joplin, así que Joplin de escritorio también lo muestra. **Quitar el símbolo** lo elimina.
- **Color** (libretas): uno de nueve colores, que se muestra como un punto junto al número de notas.

Los colores, tu propio orden y los favoritos se guardan en el formato del complemento
[Notebook Multitool](https://github.com/notDIRK/joplin-plugin-notebook-multitool), así que Joplin con el complemento
muestra lo mismo; la chincheta es una entrada adicional que las versiones antiguas del complemento simplemente
ignoran. Los datos de otros complementos se quedan exactamente como estaban. Tus aplicaciones de Joplin reciben el
cambio en su próxima sincronización. Para poner marcas hace falta tener la edición activada.

<a id="appearance"></a>
## Claro y oscuro

<img src="../screenshots/66-online-dark-en.png" alt="La vista en línea en modo oscuro" width="720">

El botón ◐ (**Apariencia**) de la cabecera de la página elige **Automática (como el sistema)**, **Clara** u
**Oscura**. *Automática* sigue el tema que elegiste en Nextcloud y, si no, el ajuste de tu dispositivo. La elección se
guarda en tu cuenta y vale para las notas, el editor, el historial de la página y los diálogos. El mismo menú tiene
**Copiar diagnóstico** (consulta [Diagnóstico](#diagnostics)).

<a id="view-settings"></a>
## Vista: interlineado, letra, ancho

<img src="../screenshots/52-view-settings-en.png" alt="El panel Vista abierto con interlineado, tamaño de letra, fuente y ancho del texto" width="720">

**Vista** (el botón *Aa Vista* encima de la nota y en el editor) cambia cómo se ven las notas, para leer y para
editar:

- **Interlineado:** Estrecho, Normal, Amplio, Muy amplio,
- **Tamaño de letra:** Pequeño, Normal, Grande, Muy grande,
- **Fuente:** Sin serifa, Con serifa, Monoespaciada,
- **Ancho del texto:** Estrecho, Medio, Ancho, Completo.

El cambio se ve al instante. Cambia **solo la presentación, nunca la nota**. Es un ajuste de tu cuenta, así que es
igual en todos los dispositivos. También se aplica a las versiones anteriores del historial de la página y a las notas
de la papelera. **Cerrar**, Escape o un clic fuera cierra el panel.


<a id="open-in-joplin"></a>
## Abrir en Joplin, copiar enlace, imprimir

Encima de cada nota (en el editor, en **Más**):

- **Abrir en Joplin** abre la nota en la aplicación Joplin de este dispositivo (si Joplin está instalado y la nota ya
  se ha sincronizado allí). Puede que el navegador pregunte una vez si puede abrir Joplin.
- **Copiar enlace** copia un enlace a esta nota en la vista en línea. Solo funciona para ti (tras iniciar sesión), no
  para otras personas; para mostrar una nota a alguien, consulta [Compartir por enlace](#share).
- **Imprimir / guardar como PDF** (en **Más** o con clic derecho en la nota de la lista) imprime la nota o la guarda
  como PDF. Desde el editor, la nota pasa antes a la vista de lectura.

<a id="attachments"></a>
## Imágenes, adjuntos y notas grandes

<img src="../screenshots/34-online-note-image-en.png" alt="Una nota con una imagen" width="720">

- **Las imágenes** se muestran dentro de la nota. Otros archivos (PDF, documentos) aparecen como enlaces de descarga.
- **Las imágenes de otros sitios web** no se cargan (por tu privacidad); se convierten en enlaces.
- **Datos de la foto:** bajo una foto puedes ver cuándo se tomó y un enlace a su lugar en un mapa (consulta
  [Enlaces de mapa](#map-links)).
- **No se dibujan:** fórmulas matemáticas, diagramas (Mermaid) y contenido de complementos aparecen como texto simple.
- **Las notas grandes** se muestran primero como texto simple. Hasta 4 MB hay un botón *Mostrar con formato*.
- **Las notas cifradas** (cifrado de extremo a extremo de Joplin) no se pueden mostrar aquí; verás un aviso. Solo tus
  aplicaciones de Joplin tienen la clave.
- **Los PDF firmados** y otros archivos nunca los modifica Note4ALL.

Para añadir tú mismo imágenes y archivos, consulta [Añadir imágenes y archivos](#attachments-upload).

<a id="map-links"></a>
## Enlaces de mapa bajo las fotos

<img src="../screenshots/62-map-links-en.png" alt="El diálogo Elegir servicio de mapas con OpenStreetMap, Google Maps y Apple Maps" width="720">

Si una foto de una nota contiene el lugar donde se tomó, debajo aparece *Lugar: … – abrir en OpenStreetMap ↗* y *(las
coordenadas se envían a OpenStreetMap)*.

- Las coordenadas van al servicio de mapas **solo cuando haces clic en el enlace**. Mostrar la nota no envía nada a
  ninguna parte.
- **Elegir servicio de mapas** (bajo la foto) decide adónde lleva el enlace: **OpenStreetMap** (predeterminado),
  **Google Maps** o **Apple Maps**; además **Nextcloud Maps** si esa aplicación está instalada en tu Nextcloud. Haz
  clic en **Guardar**. Es un ajuste de tu cuenta.

Si no quieres el lugar en tus fotos, desactiva *Conservar los datos de la foto* al subirlas (consulta
[Añadir imágenes y archivos](#attachments-upload)).

<a id="more-menu"></a>
## El menú «Más»

El botón **Más** (⋯) encima de una nota reúne lo que puedes hacer con ella:

- **Mover …** — a otra libreta (consulta [Mover](#move)),
- **Editar etiquetas** — consulta [Etiquetas](#tags-edit),
- **Insertar adjunto …** — consulta [Añadir imágenes y archivos](#attachments-upload),
- **Vista de lectura** — muestra la nota para leer en lugar de en el editor; **Abrir en el editor** la devuelve,
- **Imprimir / guardar como PDF** — consulta [Imprimir](#open-in-joplin),
- **Historial de la página** — consulta [Historial de la página](#history),
- **Exportar …** — solo si las funciones de prueba están activadas, marcado como *Prueba* (consulta
  [Funciones de prueba](#test-features)),
- **Mover a la papelera …** — consulta [La papelera](#trash).

El menú de una libreta (clic derecho en ella, o el botón **⋯** junto a la ruta arriba en la columna central) tiene:
*Nueva sublibreta …*, *Mover …*, *Cambiar nombre …*, *Mover a la papelera …*, además de ocultar y compartir. El menú de
clic derecho de una nota en la lista también tiene *Mover …* y *Mover a la papelera …*.

Estas entradas solo aparecen si tu administrador permite editar en la vista en línea; las notas cifradas tienen menos.

<a id="create"></a>
## Crear notas y libretas

<img src="../screenshots/56-new-note-en.png" alt="El menú del botón Nuevo: Nueva nota, Nueva libreta, Nueva sublibreta" width="720">

Haz clic en **+ Nuevo**, arriba en la columna central:

- **Nueva nota** — una nota nueva en la libreta en la que estás. Se abre en el editor con el cursor en el título. La
  nota se crea cuando se guarda por primera vez (consulta [Guardar automáticamente](#autosave)); hasta entonces la
  lista muestra *ahora · aún sin guardar*.
- **Nueva libreta …** — escribe el **Nombre**, elige **¿Dónde?** (el nivel superior o dentro de otra libreta) y haz
  clic en **Crear**.
- **Nueva sublibreta** — una libreta nueva dentro de la que estás.

Una nota nueva necesita una libreta: si todavía no tienes ninguna, crea una primero. Las notas y libretas nuevas
aparecen en tus aplicaciones de Joplin tras su próxima sincronización.

<a id="quick-note"></a>
## Nota rápida

<img src="../screenshots/74-quick-note-en.png" alt="Una nota rápida recién escrita, en la libreta Notas rápidas, marcada como nueva en la lista" width="720">

**Nota rápida** en la cabecera de la página (en el móvil, su icono ⚡), o **Alt+N** en cualquier lugar de la página (en Mac, no mientras escribes),
crea al instante una nota nueva y pone el cursor en su texto. La primera línea se convierte en el título mientras
escribes. La nota va a tu **libreta predeterminada**: elígela en **Aa Vista → Libreta predeterminada para notas
nuevas**; en la columna izquierda aparece marcada como *Predeterminada*. Sin libreta predeterminada, Note4ALL crea la
primera vez una libreta **Notas rápidas** y la usa a partir de entonces.

<a id="edit"></a>
## Editar una nota

<img src="../screenshots/39-edit-en.png" alt="Una nota en el editor: la barra con Guardar automáticamente, el título, el selector Con formato / Markdown y el texto" width="720">

1. Abre la nota. Si se permite editar, se abre directamente en el editor. En el móvil, el teclado solo aparece
   cuando tocas el texto.
2. Cambia el **título** o el **texto**. El texto se abre en el [editor con formato](#editor), como en un procesador
   de textos; o cambia a **Markdown** para ver el texto simple con sus marcas de formato.
3. Con **Guardar automáticamente** activado (lo predeterminado), tus cambios se guardan solos, también al salir de
   la nota; no hay botón para cerrar. Si está desactivado, haz clic en **Guardar**; si sales antes de la nota,
   Note4ALL te pregunta. Consulta [Guardar automáticamente](#autosave).

**Vista de lectura:** en **Más** (⋯), **Vista de lectura** muestra la nota para leer y **Abrir en el editor** la
devuelve al editor.

**Enlazar una nota arrastrándola** (en un ordenador con ratón): arrastra una nota de la lista al texto de la nota que
estás editando. Donde la sueltas aparece un enlace `[título](:/id)`, también en el campo Markdown.

Conviene saber:

- Guardar cambia **solo esta nota**. Tus aplicaciones de Joplin reciben el cambio en su próxima sincronización.
- Una nota que se cambió en otro lugar nunca se sobrescribe (consulta [los mensajes](#edit-messages)).
- El texto que aún no se ha guardado solo está en la página. Con el guardado automático activado, la página intenta
  guardarlo igualmente cuando sales o la pestaña pasa a segundo plano; sin conexión se pierde al cerrar la ventana.
- El cuadro **Qué pasa al editar** explica qué está protegido y qué no. Nextcloud conserva versiones anteriores de
  tus notas si su aplicación *Versiones* está activada; las encuentras en el [historial de la página](#history).

**¿Una nota se abre en la vista de lectura?** Entonces no se puede editar aquí, y una línea breve bajo los botones
explica el motivo: una nota cifrada, una copia de conflicto, una nota HTML, bloqueada o en la papelera en Joplin, de
más de 1 MB, una carpeta compartida contigo solo para leer, una carpeta de sincronización con el cifrado de extremo a
extremo de Joplin, o tu administrador desactivó la edición. Edita esas notas en Joplin.

<a id="editor"></a>
## El editor con formato

<img src="../screenshots/50-editor-en.png" alt="El editor con formato con la cinta de opciones encima del texto" width="720">

El editor muestra la nota con formato: los títulos, el texto en negrita, las listas, las casillas, las tablas y las
imágenes se ven como al leer la nota. La nota sigue siendo una nota normal de Joplin en Markdown.

**El selector Con formato / Markdown**, encima del texto, cambia el editor en cualquier momento. *Markdown* muestra el
texto simple con sus marcas de formato (`# título`, `**negrita**`), para usuarios avanzados. Tu elección se guarda en
tu cuenta.

**La cinta de opciones**, encima del texto, contiene los botones de formato (consulta
[La cinta de opciones](#ribbon)): títulos 1–3, negrita, cursiva, subrayado, tachado, resaltado, listas y listas de
tareas, sangría, cita, código, tabla, enlace, línea horizontal, adjuntar archivo, deshacer y rehacer. En una tabla
aparece la pestaña **Tabla** (**Añadir fila**, **Añadir columna**, **Eliminar fila**, **Eliminar columna**,
**Eliminar tabla**). Una imagen se hace más pequeña o más grande con su asa (*Arrastra para cambiar el tamaño*) o con
**Tamaño de imagen**. Un clic en una casilla la marca o la desmarca. Los enlaces pueden llevar a direcciones web
(`https://…`), correo (`mailto:…`) y otras notas. Al pasar el ratón por un botón ves su atajo de teclado (consulta
[Atajos de teclado](#shortcuts)).

**Modo seguro: solo cambia lo que tú cambias.** Al guardar, cada parte de la nota que no has tocado se vuelve a
escribir exactamente como estaba, byte a byte. Solo se escriben de nuevo los párrafos, listas o tablas que cambiaste.

<img src="../screenshots/51-editor-protected-en.png" alt="Una parte protegida con marco discontinuo y el botón Editar código fuente" width="720">

**Partes protegidas.** Algunas cosas el editor no puede mostrarlas sin cambiarlas: fórmulas matemáticas, diagramas
(Mermaid), HTML, el front matter al principio de una nota, notas al pie y enlaces de referencia, y Markdown poco
habitual. Aparecen como **Parte protegida** con un **marco discontinuo** y una vista previa, y se conservan tal cual.
Para cambiar una, haz clic en **Editar código fuente**: editas el Markdown de esa parte, y se guarda exactamente como
lo escribes.

**Notas que se abren en Markdown.** Si el editor no podía mostrar una nota sin cambiarla, la nota se abre en Markdown
con el aviso *Esta nota se edita como Markdown: el editor con formato no podía mostrarla sin modificarla. No se ha
cambiado nada.* Lo mismo ocurre con las notas muy grandes y si el editor no se pudo cargar.

Límites: un párrafo o una lista que cambies se escribe en el estilo Markdown propio del editor (por ejemplo `-` para
las viñetas). Las imágenes de otros sitios web tampoco se cargan en el editor; el texto pegado conserva solo su texto
y los enlaces seguros.

<a id="ribbon"></a>
## La cinta de opciones

<img src="../screenshots/73-ribbon-classic-en.png" alt="La cinta clásica con grupos con nombre y la pestaña Tabla mientras el cursor está en una tabla" width="720">

Los botones del editor están en una **cinta de opciones**, como en los programas de Office, con un único juego de
iconos claros (en modo claro y oscuro):

- **Pestañas:** **Inicio** (fuente, párrafo, listas), **Insertar** (enlace, enlace a una nota, adjunto, tabla, línea,
  bloque de código), **Vista** (ajustes de vista) y **Nota** (las acciones de la nota, también en **⋯**). Mientras el
  cursor está en una tabla aparece la pestaña **Tabla**; mientras hay una imagen seleccionada, la pestaña **Imagen**.
- **Simplificada** (la predeterminada) muestra una fila de botones; **Clásica** muestra botones más grandes en grupos
  con nombre (Fuente, Párrafo, Listas). Cambia a la derecha de las pestañas; tu elección se guarda en tu cuenta.
- **Contrae** la cinta con la flecha de la derecha o con **Ctrl+F1**; otra vez la recupera.
- **Deshacer**, **Rehacer** y el estado de guardado (*Guardando …*, *Guardado*) están en la fila de la nota, encima.
- **Atajos de la cinta:** pulsa y suelta solo la tecla **Alt** izquierda: aparecen letras en las pestañas y los botones; escribe una para
  usarla. AltGr y Ctrl+Alt nunca las muestran, así que caracteres como @ € { se escriben como siempre.
- Señala un botón para ver su nombre y su atajo. En el móvil, la cinta es una fila que se desplaza hacia los lados,
  con botones más grandes.

<a id="autosave"></a>
## Guardar automáticamente

<img src="../screenshots/53-autosave-en.png" alt="La barra del editor con el interruptor Guardar automáticamente y el estado Guardado" width="720">

El interruptor **Guardar automáticamente** está en la barra encima del texto. Está **activado** de forma
predeterminada y es un ajuste de tu cuenta (igual en todos los dispositivos).

**Activado:** la nota se guarda unos 2 segundos después de que dejes de escribir, cuando abres otra nota, vuelves
*Atrás* o sales de la página. La barra muestra *Guardando …*, *Guardado · hace 5 s* o *Sin guardar*. Ctrl+S guarda al instante. Ten en cuenta: cada estado guardado llega a todos tus
dispositivos en la próxima sincronización, también las frases a medias.

**En pausa si la nota se cambió en otro lugar.** Si la nota se modificó mientras tanto (en otro dispositivo o en
Joplin), el guardado se detiene: *En pausa: no guardado*. No se sobrescribe nada ni se hace ninguna copia hasta que
elijas:

- **Guardar mi versión como copia**: tu texto se convierte en una nota nueva a su lado; o
- **Cargar la versión más reciente**: entonces se pierden tus cambios.

**Protección contra descuidos.** Si la nota se vació o perdió más de la mitad de un texto largo, no se guarda sola:
*Se ha borrado mucho texto: el guardado automático espera.*, y la barra muestra *No guardado: confirma, por favor*.
Haz clic en **Guardar de todos modos** si era tu intención.

**Desactivado:** no se escribe nada hasta que haces clic en **Guardar**. Si sales
con cambios sin guardar, Note4ALL te pregunta: **Guardar** (escribe la nota y luego continúas), **Descartar** (se
pierden tus cambios) o **Cancelar** (volver al texto).

<a id="edit-messages"></a>
## Qué significan los mensajes al guardar

<img src="../screenshots/41-edit-conflict-en.png" alt="El mensaje de que la nota se modificó en otro lugar y tu versión se guardó como copia" width="720">

- **Guardado – aparece en Joplin tras la próxima sincronización.** (con el guardado automático desactivado; si está
  activado, la barra solo dice *Guardado*) Todo listo. El servidor ha escrito la nota y la
  ha comprobado.
- **En pausa: no guardado** (con el guardado automático): la nota se modificó en otro lugar mientras tanto. Consulta
  [Guardar automáticamente](#autosave).
- **Mientras tanto, la nota se ha modificado en otro lugar.** (con el guardado automático desactivado, al hacer clic
  en *Guardar*): alguien (o una de tus aplicaciones de Joplin) cambió la nota mientras la editabas. No se ha
  sobrescrito nada: tu texto se guardó como una **nota nueva** con *(copia de la vista en línea)* en el título, en la
  misma libreta (sin etiquetas), marcada como *nueva* en la lista. Ahora ves la otra versión. Compara las dos, copia
  lo que necesites en una de ellas y luego borra la copia.
- **Joplin está sincronizando ahora mismo; inténtalo de nuevo en un momento.** No se ha guardado nada; tu texto sigue
  en el campo. Espera un momento y haz clic en **Guardar de nuevo** (con el guardado automático, lo vuelve a intentar
  solo).
- **Guardado no confirmado** o **No guardado.** Tu texto sigue en el campo. Revisa la nota en Joplin. Si tienes
  dudas, copia tu texto en un lugar seguro.

<a id="history"></a>
## Historial de la página: versiones anteriores

<img src="../screenshots/54-history-en.png" alt="El historial de la página: una lista de versiones anteriores y los cambios de una versión respecto a la actual" width="720">

Nextcloud conserva versiones anteriores de los archivos de tus notas (su aplicación *Versiones*): una cada vez que se
cambia una nota, desde una aplicación de Joplin o en la vista en línea. **Historial de la página** (encima de la nota o
en **Más**) las muestra. Desde el editor, la nota pasa antes a la vista de lectura (los cambios sin guardar se
guardan antes, o Note4ALL te pregunta); al cerrar el historial vuelves al editor.

1. Haz clic en **Historial de la página**. La lista de la derecha muestra las versiones con fecha y hora; *actual*
   marca la nota tal como está ahora.
2. Haz clic en una versión. **Cambios** muestra lo que difiere de la actual, con el formato de la nota: lo añadido
   marcado (*+ añadido desde entonces*), lo quitado tachado (*− eliminado desde entonces*), lo que no cambió plegado.
   **Versión completa** muestra la versión como nota y **Markdown** las líneas cambiadas del texto. Varias versiones
   dentro de un minuto se distinguen por los segundos.
3. Para recuperarla, haz clic en **Restaurar como versión nueva**. El diálogo pregunta adónde:
   - **En esta nota** (lo predeterminado): el título y el texto de entonces se guardan como la versión más reciente;
     la libreta, las etiquetas y los adjuntos se quedan como están ahora. El estado actual sigue en el historial de la
     página. El botón dice **Aplicar**.
   - **Como nota nueva**: la versión antigua se convierte en una nota nueva en la misma libreta, con la fecha y la
     hora de la versión en el título. El botón dice **Crear como nota**.

Si la nota se modificó en otro lugar mientras tanto, no se sobrescribe nada: Note4ALL crea una copia.

Conviene saber: solo se compara el texto; los adjuntos no forman parte del historial. Nextcloud va reduciendo las
versiones antiguas con el tiempo (por ejemplo, una por día después de un día, una por semana después de 30 días) y las
borra cuando falta espacio. Restaurar solo funciona mientras se permita editar; las versiones HTML no se pueden restaurar. Las notas cifradas no
tienen historial de la página. Si la aplicación *Versiones* está desactivada en tu Nextcloud, el historial de la página lo
indica; pide a tu administrador que la active.

<a id="move"></a>
## Mover notas y libretas

<img src="../screenshots/57-move-en.png" alt="El diálogo Mover con un cuadro de búsqueda y la lista de libretas" width="720">

**Con el menú:** **Más → Mover …** encima de una nota, o *Mover …* en el menú de una nota o de una libreta (clic
derecho, o el **⋯** junto a la ruta).

1. Busca el destino en la lista, o escribe parte de su nombre en **Buscar libreta**.
2. Elígelo y haz clic en **Mover a “…”**. Una libreta también puede ir al **Nivel superior (en ninguna otra libreta)**.

**Arrastrando** (en un ordenador con ratón): arrastra una nota o una libreta (o varias seleccionadas) sobre una libreta
de la columna izquierda o a la lista de notas de la libreta abierta. Suelta una libreta sobre el título *Libretas*
para llevarla al nivel superior, o entre dos libretas para colocarla ahí. En el móvil no se puede arrastrar; usa el
menú. Más en [Secciones, selección múltiple, arrastrar, ordenar](#navigation).

Solo cambia la libreta; el texto, las etiquetas, los adjuntos y los enlaces se quedan. Una libreta se mueve con todo
lo que contiene. Una libreta no puede ir dentro de sí misma ni de una de sus sublibretas.

**Deshacer:** justo después, el mensaje *“…” movida a “…”* tiene un botón **Deshacer** (también Ctrl+Z mientras se
ve el mensaje). Tus aplicaciones de Joplin muestran el cambio tras su próxima sincronización.

<a id="rename"></a>
## Cambiar el nombre de una libreta

<img src="../screenshots/58-rename-en.png" alt="El diálogo para cambiar el nombre de una libreta, con el campo del nombre" width="720">

1. Abre el menú de la libreta: clic derecho en ella, o el **⋯** junto a la ruta arriba en la columna central.
2. Elige **Cambiar nombre …**, escribe el nuevo **Nombre** y haz clic en **Cambiar nombre**.

Sus notas y sublibretas se quedan como están. Justo después, el mensaje ofrece **Deshacer**. Si el nombre se cambió
en otro lugar mientras tanto, no se escribe nada; inténtalo de nuevo. Tus aplicaciones de Joplin muestran el nombre
nuevo tras su próxima sincronización.

Para cambiar el nombre de una nota, cambia su título en el [editor](#edit).

<a id="tags-edit"></a>
## Añadir y quitar etiquetas

<img src="../screenshots/59-tags-edit-en.png" alt="El cuadro de etiquetas bajo el título: etiquetas sugeridas y una etiqueta nueva para crear" width="720">

1. Haz clic en **＋ Etiqueta** bajo el título de la nota (o en **Más → Editar etiquetas**).
2. Escribe un nombre. La lista muestra **Etiquetas sugeridas**; Intro añade la primera. Si el nombre aún no existe,
   aparece **Crear la etiqueta nueva “…”**.
3. Para quitar una etiqueta de esta nota, haz clic en la **×** de su etiqueta. La etiqueta se queda para tus otras
   notas.

Si ya existe una etiqueta con el mismo nombre (con cualquier combinación de mayúsculas y minúsculas), se usa esa en
lugar de crear una segunda.

**Cuidado:** si has compartido una etiqueta por enlace, cada nota a la que des esa etiqueta **más adelante** también
será visible a través de ese enlace.

<a id="attachments-upload"></a>
## Añadir imágenes y archivos

<img src="../screenshots/61-attach-en.png" alt="El diálogo Insertar adjunto con la zona para soltar archivos y el interruptor de los datos de la foto" width="720">

Hay varias formas de añadir imágenes y archivos a una nota:

- **Más → Insertar adjunto …** (en la vista de lectura también **Adjunto** encima de la nota): arrastra archivos al cuadro (*Arrastra archivos
  aquí*) o haz clic en **Elegir archivos**, también varios a la vez. Los archivos se añaden al final de la nota.
- **En el editor:** **Adjuntar archivo** en la pestaña **Insertar** de la cinta, **pega** una captura de pantalla con Ctrl+V o
  **arrastra y suelta** un archivo en el texto. El archivo entra en la posición del cursor.
- **En el móvil:** **Hacer foto** (la cámara), **Desde fotos** (tu galería) o **Elegir archivos (varios a la vez)**.

**Conservar los datos de la foto (fecha de captura, lugar)**: este interruptor decide qué pasa con los datos dentro de
las fotos:

- **Activado** (predeterminado): la fecha de captura, el lugar y la cámara se quedan en el archivo de la imagen y se
  muestran bajo ella. Llegan a todos tus dispositivos de Joplin con la sincronización, y cualquiera a quien envíes el
  archivo puede ver el lugar.
- **Desactivado:** Note4ALL elimina estos datos antes de guardar. La foto de tu dispositivo se queda como está. Los
  formatos que no se pueden limpiar (por ejemplo HEIC o vídeo) se rechazan entonces; activa el interruptor o convierte
  el archivo.

Tu elección se recuerda para la próxima vez. Los enlaces compartidos solo muestran el lugar si allí activas *Compartir
datos de ubicación* (consulta [Datos de ubicación en las páginas compartidas](#share-location)).

Límites: como máximo **20 MB por archivo**. **No se aceptan archivos HTML ni SVG**, porque pueden contener código de
programa; consejo: guárdalos como PDF. Cada archivo se escribe y se comprueba por separado; *Cancelar los archivos
restantes* solo detiene los que aún esperan. Una nota nueva tiene que guardarse primero (escribe un título o un
texto); después puedes añadir adjuntos.

**Quitar un adjunto:** bajo una imagen, *Quitar de la nota* solo saca el enlace del texto (otros archivos: borra su
enlace en el editor). Del archivo en sí se encarga
Joplin más adelante; hasta entonces puedes deshacer el paso en el [historial de la página](#history).

<a id="trash"></a>
## La papelera

<img src="../screenshots/60-trash-en.png" alt="La papelera con una nota y una fila de notas que fueron juntas a la papelera" width="720">

**Mover a la papelera …** (en **Más**, o en el menú de una nota o de una libreta) pone una nota —o una libreta con
todo lo que contiene— en la **papelera de Joplin**. No se borra nada definitivamente. Tras la próxima sincronización
también está en la papelera de tus aplicaciones de Joplin. Justo después, el mensaje ofrece **Deshacer**.

**Papelera**, abajo en la columna izquierda, muestra lo que contiene. Una nota en la papelera solo se puede leer.

- **Restaurar** la devuelve a donde estaba. Si su libreta ya no existe o está ella misma en la papelera, eliges adónde
  va la nota; una libreta cuya libreta superior ya no existe va al nivel superior.
- Restaurar una **libreta** devuelve lo que fue a la papelera con ella: las notas y libretas que contiene cuya hora de
  papelera está a 2 segundos como máximo de la de la libreta (Joplin las mueve con pocos milisegundos de diferencia).
  Lo que borraste antes por separado (más de 2 segundos antes) se queda en la papelera, igual que el contenido de una
  sublibreta que se queda allí. *Restaurar* de Joplin devuelve todo lo que hay en la libreta.
- **Fueron juntos a la papelera: …** es una fila para elementos que fueron a la papelera en el mismo momento sin su
  libreta. Al abrirla dice por qué: *Mover una libreta a la papelera se interrumpió a medias* solo cuando Note4ALL
  registró que su propio traslado se interrumpió; si no, *en el mismo momento*, por ejemplo notas que borraste juntas
  en Joplin. **Restaurar** los devuelve todos a su sitio; también puedes restaurar cada uno por separado.
- Si vuelves a mover una libreta a la papelera tras una interrupción así, los elementos del traslado interrumpido
  reciben también la nueva hora, para que al restaurar la libreta vuelva todo. Las notas que habías borrado antes por
  separado (también varias a la vez en Joplin) conservan su propia hora: al restaurar la libreta se quedan en la
  papelera.

**Solo Joplin borra definitivamente:** cuando vacías allí la papelera, o automáticamente tras el plazo fijado en Joplin
(90 días de forma predeterminada). Note4ALL nunca borra definitivamente.

<a id="shortcuts"></a>
## Atajos de teclado

En un Mac, usa ⌘ en lugar de Ctrl (y ⌥ en lugar de Alt).

**En el editor:**

| Teclas | Hace |
|---|---|
| Ctrl+S | guardar ahora |
| Ctrl+1 | lista de tareas; en una línea de tarea: marcar o desmarcar |
| Ctrl+Alt+1, 2, 3 | título 1, 2, 3 (otra vez: vuelve a texto normal) |
| Ctrl+B, Ctrl+I, Ctrl+U | negrita, cursiva, subrayado |
| Ctrl+Alt+X | tachado |
| Ctrl+Alt+H | resaltado |
| Ctrl+E | código |
| Ctrl+K | enlace |
| Ctrl+. | lista con viñetas |
| Ctrl+/ (teclado alemán: Ctrl+Mayús+7) | lista numerada |
| Tab, Mayús+Tab | aumentar o reducir la sangría de un elemento de lista; Tab en la última celda de una tabla añade una fila |
| Ctrl+Z, Ctrl+Y (Mac: ⌘Z, ⌘⇧Z) | deshacer, rehacer |
| Alt (pulsada y soltada sola) | atajos de la cinta |
| Ctrl+F1 | contraer o mostrar la cinta |

En la barra de herramientas, las teclas de flecha pasan de un botón a otro y Escape vuelve al texto. En *Editar código
fuente*, Escape o Ctrl+Intro terminan. Los caracteres que se escriben con AltGr (como ² ³ { @ €) siempre se escriben,
nunca se toman como atajo.

**En otros lugares:**

| Teclas | Hace |
|---|---|
| Ctrl+Z | deshacer un movimiento, un cambio de nombre o el paso a la papelera, mientras se ve su mensaje (no dentro del editor ni en un campo de texto) |
| Mayús+F10 o la tecla de menú | abrir el menú de una nota, libreta o etiqueta de la lista |
| Flecha abajo sobre *Más* o *⋯* | abrir ese menú |
| Teclas de flecha sobre una línea de columna | cambiar el ancho de la columna |
| Escape | cerrar un diálogo, un menú, un cuadro de ayuda o el historial de la página |
| Intro en un campo de nombre | confirmar (crear, cambiar nombre) |
| ? | ver todos los atajos (también el botón ⌨ junto a la búsqueda y el enlace de cada ventana de ayuda) |
| / o Ctrl+E | ir a la búsqueda |
| Alt+N | [nota rápida](#quick-note) en la libreta predeterminada |
| Ctrl+Alt+N | nota nueva (en la libreta mostrada) |
| Ctrl+clic, Mayús+clic, Ctrl+A, Mayús+teclas de flecha | seleccionar varias notas o libretas; Escape borra la selección |
| Alt+↑, Alt+↓ | subir o bajar una libreta (orden propio) |
| * y − del teclado numérico | desplegar o plegar todo lo que hay debajo de una libreta |
| Flecha arriba, abajo (Inicio, Fin) | libreta o nota anterior o siguiente de su columna; derecha, izquierda: abrir o cerrar una libreta |
| F2 o doble clic en una libreta | cambiarle el nombre |
| Supr en una nota de la lista | moverla a la papelera (pregunta antes; Intro confirma, el mensaje ofrece deshacerlo) |
| Intro o flecha abajo en el título del editor | pasar al texto |

Los atajos de la página (?, /, Ctrl+E, las flechas) funcionan cuando ningún campo de texto tiene el foco.

<a id="share"></a>
## Compartir por enlace

<img src="../screenshots/35-share-dialog-en.png" alt="El diálogo de compartir de una libreta" width="720">

Puedes mostrar una nota, una libreta entera o todas las notas con una etiqueta a alguien sin cuenta de Nextcloud. Esa
persona recibe un enlace a una página que **solo puede leer**.

1. En la vista en línea, haz clic derecho en la nota, la libreta o la etiqueta (en el móvil: mantenla pulsada,
   consulta [En el móvil](#phone)).
2. Elige **Compartir …**. El diálogo indica cuántas notas serán visibles.
3. Elige:
   - **incluir sublibretas** (para una libreta),
   - **Caduca a los** … días: todo enlace termina,
   - una **contraseña** (**Generar** crea una buena; tu administrador puede exigirla),
   - si se muestra tu nombre visible,
   - **Compartir datos de ubicación**: desactivado de forma predeterminada (consulta
     [Datos de ubicación](#share-location)).
4. Haz clic en **Crear enlace**, luego en **Copiar**, y envía el enlace.
5. Envía la contraseña **por otra vía** distinta del enlace (por ejemplo, el enlace por correo y la contraseña por
   teléfono).

**Nunca se comparte:** etiquetas y marcas de Multitool, notas y libretas que hayas ocultado, notas cifradas, conflictos
y la papelera. **Cuidado con las etiquetas:** un enlace a una etiqueta también muestra cada nota a la que des esa
etiqueta **más adelante**.

**Adjuntos:** quien recibe el enlace puede abrir y descargar los adjuntos de las notas compartidas. Las fotos se
entregan sin sus datos de ubicación, salvo que los actives (consulta la sección siguiente).

Si el menú dice *Compartir: no permitido por el administrador* (o que el elemento está cifrado u oculto), ese elemento
no se puede compartir. Un elemento que ya está compartido muestra en su lugar **Gestionar enlace compartido …**.

<a id="share-location"></a>
## Datos de ubicación en las páginas compartidas

Los móviles guardan en cada foto dónde y cuándo se tomó; a menudo es la dirección de tu casa. Por eso las páginas
compartidas omiten estos datos de forma predeterminada:

- **Compartir datos de ubicación desactivado** (predeterminado): las fotos (JPEG, PNG, WebP, GIF) se muestran sin
  lugar, fecha de captura ni datos de la cámara; Note4ALL elimina los datos de una copia al enviarla, tus originales no
  cambian. Las imágenes que no se pueden limpiar (HEIC, TIFF, AVIF, de más de 20 MB) y los **vídeos** no se muestran,
  porque los móviles también escriben el lugar en ellos.
- **Activado:** las imágenes y los vídeos se entregan tal como están guardados, con sus datos de ubicación.
- **Solo se limpian las imágenes.** Los PDF, documentos de Office, archivos ZIP y todos los demás archivos se entregan
  siempre tal como están guardados, con todo lo que llevan dentro (autor, comentarios, ediciones anteriores, fotos
  incrustadas con su lugar). Los PDF firmados quedan intactos. Revisa esos archivos antes de compartirlos.

El interruptor se ajusta para cada enlace, en el diálogo de compartir y en **Editar** dentro de *Compartido*; se aplica
con **Guardar** o **Crear enlace**. Los enlaces creados antes de Note4ALL 0.5.0 lo tienen **desactivado** tras la
actualización.

<a id="share-manage"></a>
## Gestionar tus enlaces

<img src="../screenshots/36-share-link-en.png" alt="Justo después de crear un enlace: Copiar, contador de visitas, Enlace activo, Nuevo enlace, Revocar definitivamente" width="720">

Justo después de crear un enlace, el diálogo lo muestra con **Copiar**, el contador de visitas, **Enlace activo**,
**Nuevo enlace** y **Revocar definitivamente**. Más adelante encuentras todos los enlaces en un solo lugar:

Haz clic en **Compartido** arriba en la columna izquierda. Verás todos tus enlaces con su estado, caducidad y número de
visitas. Para cada enlace:

- **Editar**: cambiar la caducidad, la contraseña, si se muestra tu nombre y *Compartir datos de ubicación*,
- **Copiar**: volver a copiar el enlace,
- **Desactivar** / **Activar**: pausar el enlace (muestra "no válido") y volver a activarlo,
- **Nuevo enlace**: el enlace antiguo deja de funcionar al instante; envía el nuevo,
- **Revocar**: borrar el enlace compartido definitivamente (la página pregunta una vez más).

El contador de visitas no guarda direcciones IP. Los enlaces caducados se borran 30 días después de terminar.

<a id="share-recipient"></a>
## Lo que ve quien recibe el enlace

<img src="../screenshots/38-shared-page-en.png" alt="La página compartida: la lista de notas compartidas y una nota" width="720">

1. Quien lo recibe abre el enlace en cualquier navegador, sin cuenta y sin aplicación.
2. Si hay contraseña, la escribe una vez; ese navegador la recuerda hasta 12 horas.
3. Ve la lista de notas compartidas y puede recorrerlas. Se muestran las imágenes de las notas compartidas (sin datos
   de ubicación, salvo que los hayas activado).

Quien recibe el enlace no puede cambiar la página, los buscadores no la encuentran y no ejecuta scripts. Los enlaces a
notas no compartidas aparecen como "(nota no compartida)"; *Enlazada desde* solo muestra notas del mismo enlace. Tras
10 contraseñas incorrectas, el enlace se bloquea durante 15 minutos.

<a id="phone"></a>
## En el móvil

<img src="../screenshots/33-online-mobile-en.png" alt="En el móvil: primero las libretas, luego la lista, luego la nota" width="720">

En una pantalla pequeña, la vista en línea muestra una columna cada vez: libretas → notas → la nota. **Atrás**, arriba,
te lleva un paso atrás.

El menú de un elemento (compartir, ocultar, filtrar, mover) se abre en el ordenador con un clic derecho. En el móvil,
mantén pulsado el elemento: funciona en Chrome en Android; Safari en el iPhone puede que no abra el menú (aún no
probado). El botón **⋯** junto a la ruta y el botón **Más** encima de una nota funcionan en todas partes.

<img src="../screenshots/65-editor-phone-en.png" alt="El editor con formato en el móvil, con la cinta en una fila" width="720">

La edición también funciona en el móvil: la cinta es una fila que se desplaza hacia los lados, y los
botones se quedan arriba, encima del teclado. **Hacer foto** y **Desde fotos** añaden imágenes directamente desde el
móvil (consulta [Añadir imágenes y archivos](#attachments-upload)). En el móvil no se puede mover arrastrando; usa
**Mover …**.

<a id="home-screen"></a>
## En la pantalla de inicio

<img src="../screenshots/43-home-screen-en.png" alt="Consejo: añádelo a la pantalla de inicio, con los pasos para Android y iPhone" width="720">

Puedes poner la vista en línea en la pantalla de inicio de tu móvil y abrirla como una aplicación. En el móvil aparece
una vez un consejo abajo (se va solo a los 20 segundos o con ✕). Toca **Cómo hacerlo** para ver los pasos:

- **Android (Chrome):** menú ⋮ → *Añadir a pantalla de inicio* o *Instalar aplicación*.
- **iPhone (Safari):** Compartir □↑ → *Añadir a pantalla de inicio*.

No se guarda nada de tus notas en el móvil, así que el icono necesita conexión a internet. Puede que tengas que iniciar
sesión en Nextcloud una vez en la ventana nueva. (Probado en Chrome; todavía no en un iPhone real.)

<a id="share-target"></a>
## Compartir con Note4ALL desde otras aplicaciones

Cuando la vista en línea está en la pantalla de inicio de un móvil Android (instalada desde Chrome):

- **Compartir → Note4ALL:** en otra aplicación (un navegador, un servicio de mensajería), elige *Compartir* y luego
  **Note4ALL**. La vista en línea abre una **nota nueva** con el título, el texto o la dirección compartidos.
- **New note** (*nota nueva*) como acceso directo: mantén pulsado el icono de Note4ALL en la pantalla de inicio y elige
  **New note**.

La nota nueva va a la libreta de la nota que cambiaste por última vez. Una línea sobre el título indica que el texto
viene de un enlace compartido o de otra app y aún no se ha guardado: revísalo antes de guardar. **El texto compartido desde otra aplicación
nunca se guarda automáticamente**, aunque *Guardar automáticamente* esté activado: haz clic en **Guardar**. Si sales,
Note4ALL pregunta *Guardar* / *Descartar* / *Cancelar*. Una nota abierta con el acceso directo *New note* sigue el
interruptor como siempre. Una nota nueva necesita una libreta: si aún no tienes ninguna, crea una primero. (Solo Android: Safari en el iPhone no ofrece compartir con aplicaciones web.)

<a id="test-features"></a>
## Funciones de prueba

<img src="../screenshots/69-test-features-en.png" alt="Los ajustes personales con el interruptor de las funciones de prueba, y el menú Más con Exportar marcado como Prueba" width="720">

Las funciones de prueba son funciones sin terminar que puedes probar antes. Llegan **sin ninguna garantía**: pueden
cambiar o desaparecer en la próxima versión.

- Primero tu **administrador** tiene que permitirlas (*Permitir funciones de prueba*).
- Después **tú** las activas en *Ajustes personales → Note4ALL → Funciones de prueba*.
- En la vista en línea están marcadas como **Prueba**.

**Exportar** (la primera función de prueba): **Más → Exportar …** descarga la nota abierta como archivo ZIP en
Markdown (con front matter y sus adjuntos). No cambia nada en tus notas. Las notas cifradas no se pueden exportar.
Solo se ejecuta una exportación por usuario a la vez; si inicias una segunda mientras tanto, la página te pide que
esperes hasta que termine la primera descarga. El servidor ejecuta como máximo dos exportaciones a la vez (de todos
los usuarios) y mantiene espacio libre en su disco temporal; si está ocupado o le falta espacio, la página lo dice y
no se exporta nada: inténtalo más tarde.

<a id="privacy"></a>
## Qué se guarda y dónde (privacidad)

- **Vista en línea:** no se guarda nada de tus notas en el navegador (ni base de datos ni caché). Buena para
  ordenadores compartidos. Tus preferencias (anchos de columna, elementos ocultos, guardado automático, modo del
  editor, vista, servicio de mapas) se guardan en tu cuenta de Nextcloud.
- **Aplicación web de Joplin:** guarda una **copia sin cifrar** de tus notas en cada navegador donde la abres, aunque
  uses el cifrado de Joplin. Cerrar la sesión de Nextcloud **no** borra esta copia. En un ordenador que usan otras
  personas, usa una ventana privada o borra después los datos del sitio en los ajustes del navegador. En tus propios
  dispositivos, la copia la protegen el bloqueo del dispositivo y el cifrado del disco.
- **Fotos que subes:** conservan el lugar y la fecha de captura, salvo que desactives *Conservar los datos de la
  foto*.
- **Enlaces compartidos:** quien tenga el enlace (y la contraseña, si la hay) puede leer lo que compartiste y
  descargar sus adjuntos, hasta que caduque o lo revoques. Los datos de ubicación de las fotos, solo si los activaste. Las copias limpias de sus imágenes se guardan en los datos de la app en el servidor (no en tus archivos) hasta que el enlace se revoca, se desactiva o caduca, como máximo 7 días.
- **Enlaces de mapa:** las coordenadas de una foto van al servicio de mapas solo cuando haces clic en el enlace.
- **Tus notas se quedan en tu servidor.** La vista en línea las presenta en tu servidor Nextcloud; no se envía nada a
  otro sitio.

<a id="diagnostics"></a>
## Diagnóstico para buscar errores

Si la vista en línea se comporta de forma rara (una columna se queda vacía, el guardado se atasca), quien te ayuda
puede ver más con un **registro de diagnóstico**. Abre el menú **Apariencia** (el botón redondo de arriba a la derecha)
y elige **Copiar diagnóstico**. El texto va al portapapeles y se muestra en un diálogo, para que puedas leerlo antes de
compartirlo.

**Qué contiene:** la versión de la app; el navegador (nombre, versión principal, sistema, tamaño de la ventana); el
idioma y si la edición está activada; los últimos **500** eventos de esta página: peticiones (método, dirección con cada
ID sustituido por `:id`, solo los *nombres* de parámetros como `q` o `folder`, nunca sus valores, estado, duración y si
el servidor aún estaba leyendo tus notas), errores de script (el mensaje sin partes entre comillas, direcciones ni IDs,
con archivo y línea) y el *tipo* de un cambio de vista o de nota (por ejemplo «view folder», «note open», «edit
start»).

**Qué no contiene:** ni títulos de notas, libretas o etiquetas, ni textos de notas, ni términos de búsqueda, ni nombres
de archivo, ni IDs, ni tu nombre de usuario. Como última protección, la página quita del texto, antes de copiarlo, cada
título que ha mostrado.

**Dónde se guarda:** solo en la memoria de esta pestaña del navegador. No se guarda ni se envía nada; desaparece al
cerrar o recargar la página. Tú decides si compartes el texto copiado, por ejemplo en una incidencia en GitHub.

<a id="admin"></a>
## Para administradores

En *Ajustes de administración → Note4ALL*:

- **Dirección de notas**: un segundo nombre de tu Nextcloud para la aplicación web de Joplin (necesario para que
  arranque, salvo que decidas ejecutarla en la dirección de Nextcloud). Consulta el
  [README](../README.md#notes-address-admin).
- **Permitir editar notas en la vista en línea**: activado de forma predeterminada. Abarca editar, crear, mover,
  cambiar nombres, etiquetas, adjuntos, restaurar desde el historial de la página y la papelera. Si lo desactivas, la
  vista en línea solo lee.
- **Versiones:** la página indica si Nextcloud conserva versiones de los archivos (aplicación *Versiones*). Sin ella
  no hay historial de la página ni red de seguridad para estados anteriores de una nota.
- **Funciones de prueba**: desactivadas de forma predeterminada. *Permitir funciones de prueba (cada usuario decide si
  las activa)*.
- **Compartir por enlace**: desactivado de forma predeterminada. Elige los grupos que pueden compartir, si se exige
  contraseña (sí de forma predeterminada), la caducidad predeterminada y la máxima en días, si se pueden compartir
  libretas y etiquetas, y el máximo de enlaces activos por usuario. *Eliminar todos los enlaces* (con la confirmación
  marcada) quita todos los enlaces. Las reglas de compartición de Nextcloud también se aplican; gana la más estricta.
  Tras la actualización a 0.5.0, los enlaces existentes no comparten datos de ubicación.

Antes de quitar la aplicación definitivamente, pulsa *Eliminar todos los enlaces*. Detalles: [README](../README.md) y
[SECURITY.md](../SECURITY.md) (en inglés).

<a id="help"></a>
## Problemas y ayuda

- **"No hay ninguna carpeta Joplin en tus archivos"**: tu carpeta de Joplin tiene otro nombre o está en otro sitio.
  Indícala en *Ajustes personales → Note4ALL*.
- **Falta una nota nueva de Joplin**: espera a que Joplin sincronice y vuelve a cargar la página.
- **El guardado se ha detenido (*En pausa*)**: la nota se modificó en otro lugar; elige *Guardar mi versión como copia*
  o *Cargar la versión más reciente* (consulta [Guardar automáticamente](#autosave)).
- **Una parte de una nota tiene un marco discontinuo**: está protegida; usa *Editar código fuente* (consulta
  [El editor con formato](#editor)).
- **"Tu almacenamiento de Nextcloud está lleno"**: no se ha escrito nada; borra archivos en Nextcloud o pide más
  espacio a tu administrador.
- **La aplicación web se queda en "Loading"**: cierra la pestaña y abre Note4ALL de nuevo desde el menú de Nextcloud.
- **La aplicación web dice que preguntes a tu administrador**: la dirección de notas aún no está configurada; tu
  administrador tiene que hacerlo una vez.
- **Algo falla en la vista en línea**: copia el [diagnóstico](#diagnostics) y añádelo a tu pregunta.
- **Otra cosa**: pregunta a tu administrador de Nextcloud o abre una incidencia en
  <https://github.com/notDIRK/note4all/issues>. Por favor, nunca publiques allí contraseñas ni el contenido de notas
  privadas.
