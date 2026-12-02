<?php
$db = '/etc/fasim-export/becas/becas.sqlite';
$dir = dirname($db);
if (!is_dir($dir)) {
    mkdir($dir, 0770, true);
}
$pdo = new PDO('sqlite:' . $db);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('PRAGMA journal_mode=WAL');
$pdo->exec("CREATE TABLE IF NOT EXISTS registros (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  nombre TEXT NOT NULL,
  nombre_norm TEXT NOT NULL,
  empresa TEXT NOT NULL,
  celular TEXT NOT NULL UNIQUE,
  ciudad TEXT NOT NULL,
  ip TEXT,
  user_agent TEXT,
  created_at TEXT NOT NULL
)");
$pdo->exec("CREATE TABLE IF NOT EXISTS intentos (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ip TEXT NOT NULL,
  created_at TEXT NOT NULL
)");
$pdo->exec('CREATE INDEX IF NOT EXISTS idx_reg_created ON registros(created_at)');
$pdo->exec('CREATE INDEX IF NOT EXISTS idx_reg_nombre_norm ON registros(nombre_norm)');
$pdo->exec('CREATE INDEX IF NOT EXISTS idx_int_ip ON intentos(ip, created_at)');
echo "db_ok\n";
