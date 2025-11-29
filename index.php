<?php
$tema = strtolower(trim($_GET['tema'] ?? 'claro'));
if (!in_array($tema, ['oscuro','claro'], true)) $tema = 'claro';
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <title>Parcial 2 Emiliano Rivarola</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="style.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="theme-<?php echo h($tema); ?>">

  <div class="container">
    <form class="busqueda" id="formBusq" onsubmit="return false;">
      <input id="q" placeholder="Buscar por título…">
      <select id="categoria"></select>
      <select id="tema">
        <option value="claro"  <?php echo $tema==='claro' ? 'selected' : ''; ?>>Tema claro</option>
        <option value="oscuro" <?php echo $tema==='oscuro' ? 'selected' : ''; ?>>Tema oscuro</option>
      </select>
      <button id="btnAplicar">Aplicar</button>
    </form>

    <p class="muted" id="estado">Cargando…</p>
    <section class="grid" id="grid"></section>
  </div>

  <div class="container" style="padding-top:0">
  <h2>Agregar ítem</h2>
  <form id="formAdd" onsubmit="return false;" style="display:grid;gap:8px;max-width:560px">
    <input name="titulo" placeholder="Título" required>
    <input name="categoria" placeholder="Categoría" required>
    <textarea name="descripcion" rows="3" placeholder="Descripción" required></textarea>
    <input name="imagen" type="url" placeholder="URL de imagen (opcional)">
    <button>Guardar</button>
  </form>
</div>

  <footer class="container">
    <span class="muted">Tema por URL: <code>?tema=claro</code> | <code>?tema=oscuro</code></span>
  </footer>

<script>
const grid = document.getElementById('grid');
const estado = document.getElementById('estado');
const selCat = document.getElementById('categoria');
const inpQ = document.getElementById('q');
const selTema = document.getElementById('tema');
const btnAplicar = document.getElementById('btnAplicar');

function paramsFromUI() {
  const p = new URLSearchParams();
  if (inpQ.value.trim()) p.set('q', inpQ.value.trim());
  if (selCat.value.trim()) p.set('categoria', selCat.value.trim());
  return p.toString();
}

function escapeHtml(text) {
  const div = document.createElement('div');
  div.textContent = text;
  return div.innerHTML;
}

async function fetchItems() {
  estado.textContent = 'Cargando…';
  grid.innerHTML = '';
  try {
    const qs = paramsFromUI();
    const url = 'api.php?op=list' + (qs ? '&'+qs : '');
    const res = await fetch(url);
    const data = await res.json();
    if (!data.ok) {
      estado.textContent = 'Error al cargar';
      await Swal.fire({
        icon: 'error',
        title: 'Error',
        text: 'No se pudieron cargar los ítems',
        confirmButtonColor: 'var(--primary)'
      });
      return;
    }

  const cats = Array.from(new Set(data.items.map(it => it.categoria))).sort();
  const catSelected = selCat.value;
  selCat.innerHTML = '<option value="">Todas las categorías</option>' +
    cats.map(c => `<option value="${escapeHtml(c)}">${escapeHtml(c)}</option>`).join('');
  if (catSelected && Array.from(selCat.options).some(opt => opt.value === catSelected)) {
    selCat.value = catSelected;
  }

  if (!data.items.length) {
    estado.textContent = 'Sin resultados';
    return;
  }
  estado.textContent = `Mostrando ${data.items.length} ítems`;
  grid.innerHTML = data.items.map(it => {
    const titulo = escapeHtml(it.titulo || '');
    const categoria = escapeHtml(it.categoria || '');
    const descripcion = escapeHtml(it.descripcion || '');
    const imagen = escapeHtml(it.imagen || '');
    const imgTag = imagen ? `<img src="${imagen}" alt="Imagen de ${titulo}">` : '<div style="width:100%;height:160px;background:var(--border);display:flex;align-items:center;justify-content:center;color:var(--muted)">Sin imagen</div>';
    return `
    <article class="card">
      ${imgTag}
      <div class="body">
        <div class="badge">${categoria}</div>
        <h3 style="margin:0;font-size:16px">${titulo}</h3>
        <p class="muted" style="margin:0">${descripcion}</p>
      </div>
    </article>
  `;
  }).join('');
  } catch (error) {
    estado.textContent = 'Error al cargar';
    await Swal.fire({
      icon: 'error',
      title: 'Error de conexión',
      text: 'No se pudo conectar con el servidor',
      confirmButtonColor: 'var(--primary)'
    });
  }
}

function aplicarTema(tema) {
  document.body.className = 'theme-' + tema;
}

btnAplicar.addEventListener('click', () => {
  const url = new URL(location.href);
  url.searchParams.set('tema', selTema.value);
  history.replaceState({}, '', url);
  aplicarTema(selTema.value);
  fetchItems();
});

(function initFromURL(){
  const url = new URL(location.href);
  inpQ.value = url.searchParams.get('q') || '';
  const catFromURL = url.searchParams.get('categoria') || '';
  if (catFromURL) {
    selCat.value = catFromURL;
  }
  const temaFromURL = url.searchParams.get('tema') || 'claro';
  if (selTema.value !== temaFromURL) {
    selTema.value = temaFromURL;
  }
  aplicarTema(temaFromURL);
})();
fetchItems();

const formAdd = document.getElementById('formAdd');
formAdd.addEventListener('submit', async (e) => {
  e.preventDefault();
  
  Swal.fire({
    title: 'Guardando...',
    text: 'Por favor espera',
    allowOutsideClick: false,
    allowEscapeKey: false,
    didOpen: () => {
      Swal.showLoading();
    }
  });

  try {
    const body = Object.fromEntries(new FormData(formAdd).entries());
    const res = await fetch('api.php?op=add', {
      method:'POST',
      headers:{'Content-Type':'application/json'},
      body: JSON.stringify(body)
    });
    const data = await res.json();
    
    if (!res.ok || !data.ok){
      let errorMsg = data.error || 'Error desconocido';
      if (data.errors) {
        const errorList = Object.entries(data.errors).map(([k,v]) => `${k}: ${v}`).join('<br>');
        errorMsg = errorList;
      }
      
      await Swal.fire({
        icon: 'error',
        title: 'Error al guardar',
        html: errorMsg,
        confirmButtonColor: 'var(--primary)'
      });
      return;
    }
    
    await Swal.fire({
      icon: 'success',
      title: '¡Éxito!',
      text: 'El ítem se agregó correctamente',
      confirmButtonColor: 'var(--primary)',
      timer: 2000,
      timerProgressBar: true
    });
    
    formAdd.reset();
    fetchItems();
  } catch (error) {
    await Swal.fire({
      icon: 'error',
      title: 'Error de conexión',
      text: 'No se pudo conectar con el servidor: ' + error.message,
      confirmButtonColor: 'var(--primary)'
    });
  }
});
</script>
</body>
</html>
