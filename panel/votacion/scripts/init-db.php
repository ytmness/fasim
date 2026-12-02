<?php
$db = '/etc/fasim-export/votacion/votos.sqlite';
$dir = dirname($db);
if (!is_dir($dir)) {
    mkdir($dir, 0770, true);
}
$pdo = new PDO('sqlite:' . $db);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('PRAGMA journal_mode=WAL');
$pdo->exec('PRAGMA foreign_keys=ON');
$pdo->exec("CREATE TABLE IF NOT EXISTS votos (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  nombre TEXT NOT NULL,
  nombre_norm TEXT NOT NULL,
  nomina TEXT NOT NULL DEFAULT '',
  telefono TEXT NOT NULL DEFAULT '',
  correo TEXT NOT NULL DEFAULT '',
  opcion TEXT NOT NULL CHECK (opcion IN ('regalo', 'rifa')),
  ip TEXT,
  user_agent TEXT,
  created_at TEXT NOT NULL
)");
foreach ([
    'idx_votos_nombre_norm' => 'nombre_norm',
    'idx_votos_created_at' => 'created_at',
    'idx_votos_opcion' => 'opcion',
    'idx_votos_nomina' => 'nomina',
    'idx_votos_correo' => 'correo',
] as $name => $col) {
    $pdo->exec("CREATE INDEX IF NOT EXISTS {$name} ON votos({$col})");
}
// migrate if older schema
$cols = [];
foreach ($pdo->query('PRAGMA table_info(votos)') as $row) {
    $cols[$row['name']] = true;
}
foreach (['nomina', 'telefono', 'correo'] as $col) {
    if (!isset($cols[$col])) {
        $pdo->exec("ALTER TABLE votos ADD COLUMN {$col} TEXT NOT NULL DEFAULT ''");
    }
}
echo "db_ok\n";
