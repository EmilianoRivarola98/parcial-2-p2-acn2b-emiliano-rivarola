<?php
header('Content-Type: application/json; charset=utf-8');

error_reporting(E_ALL);
ini_set('display_errors', 0);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$op = $_GET['op'] ?? 'list';

$dataFile = __DIR__ . '/data/items.json';

function read_items(string $file): array {
  if (!file_exists($file)) {
    $dir = dirname($file);
    if (!is_dir($dir)) {
      mkdir($dir, 0755, true);
    }
    file_put_contents($file, '[]');
    return [];
  }
  $json = file_get_contents($file);
  if ($json === false) {
    return [];
  }
  $arr = json_decode($json, true);
  if (json_last_error() !== JSON_ERROR_NONE) {
    return [];
  }
  return is_array($arr) ? $arr : [];
}

function write_items(string $file, array $items): bool {
  $dir = dirname($file);
  if (!is_dir($dir)) {
    if (!mkdir($dir, 0755, true)) {
      return false;
    }
  }
  if (file_exists($file) && !is_writable($file)) {
    return false;
  }
  if (!is_writable($dir)) {
    return false;
  }
  $json = json_encode($items, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);
  if ($json === false) {
    return false;
  }
  $result = file_put_contents($file, $json, LOCK_EX);
  return $result !== false;
}

function next_id(array $items): int {
  $max = 0;
  foreach ($items as $it) { if (($it['id'] ?? 0) > $max) $max = $it['id']; }
  return $max + 1;
}

if ($method === 'GET' && $op === 'list') {
  try {
    $q = filter_input(INPUT_GET,'q',FILTER_SANITIZE_SPECIAL_CHARS) ?: '';
    $cat = filter_input(INPUT_GET,'categoria',FILTER_SANITIZE_SPECIAL_CHARS) ?: '';
    $items = read_items($dataFile);

    $filtered = array_values(array_filter($items, function($it) use($q,$cat){
      $okQ = $q === '' || stripos($it['titulo'] ?? '', $q) !== false;
      $okC = $cat === '' || strcasecmp($it['categoria'] ?? '', $cat) === 0;
      return $okQ && $okC;
    }));

    echo json_encode(['ok'=>true,'items'=>$filtered], JSON_UNESCAPED_UNICODE);
    exit;
  } catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['ok'=>false,'error'=>'Error al leer datos: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
    exit;
  }
}

if ($method === 'POST' && $op === 'add') {
  try {
    $raw = file_get_contents('php://input');
    if ($raw === false) {
      http_response_code(400);
      echo json_encode(['ok'=>false,'error'=>'No se pudo leer el cuerpo de la petición'], JSON_UNESCAPED_UNICODE);
      exit;
    }
    
    $body = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($body)) {
      http_response_code(400);
      echo json_encode(['ok'=>false,'error'=>'JSON inválido: ' . json_last_error_msg()], JSON_UNESCAPED_UNICODE);
      exit;
    }
    
    $titulo = trim($body['titulo'] ?? '');
    $categoria = trim($body['categoria'] ?? '');
    $descripcion = trim($body['descripcion'] ?? '');
    $imagen = trim($body['imagen'] ?? '');

    $errors = [];
    if ($titulo==='') $errors['titulo']='Requerido';
    if ($categoria==='') $errors['categoria']='Requerido';
    if ($descripcion==='') $errors['descripcion']='Requerido';

    if ($errors){
      http_response_code(422);
      echo json_encode(['ok'=>false,'errors'=>$errors], JSON_UNESCAPED_UNICODE);
      exit;
    }

    $items = read_items($dataFile);
    $new = [
      'id' => next_id($items),
      'titulo' => $titulo,
      'categoria' => $categoria,
      'descripcion' => $descripcion,
      'imagen' => $imagen
    ];
    $items[] = $new;
    
    if (!write_items($dataFile, $items)) {
      http_response_code(500);
      $errorMsg = 'No se pudo guardar';
      if (!is_writable(dirname($dataFile))) {
        $errorMsg .= ': El directorio no tiene permisos de escritura';
      } elseif (file_exists($dataFile) && !is_writable($dataFile)) {
        $errorMsg .= ': El archivo no tiene permisos de escritura';
      }
      echo json_encode(['ok'=>false,'error'=>$errorMsg], JSON_UNESCAPED_UNICODE);
      exit;
    }
    
    echo json_encode(['ok'=>true,'item'=>$new], JSON_UNESCAPED_UNICODE);
    exit;
  } catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['ok'=>false,'error'=>'Error del servidor: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
    exit;
  }
}

http_response_code(404);
echo json_encode(['ok'=>false,'error'=>'op no soportada']);
