-- Votos fin de año FASIM — fuera del web root
PRAGMA journal_mode=WAL;
PRAGMA foreign_keys=ON;

CREATE TABLE IF NOT EXISTS votos (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  nombre TEXT NOT NULL,
  nombre_norm TEXT NOT NULL,
  nomina TEXT NOT NULL DEFAULT '',
  telefono TEXT NOT NULL DEFAULT '',
  correo TEXT NOT NULL DEFAULT '',
  opcion TEXT NOT NULL CHECK (opcion IN ('regalo', 'rifa')),
  empresa TEXT NOT NULL DEFAULT 'schneider',
  ip TEXT,
  user_agent TEXT,
  created_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_votos_nombre_norm ON votos(nombre_norm);
CREATE INDEX IF NOT EXISTS idx_votos_created_at ON votos(created_at);
CREATE INDEX IF NOT EXISTS idx_votos_opcion ON votos(opcion);
CREATE INDEX IF NOT EXISTS idx_votos_nomina ON votos(nomina);
CREATE INDEX IF NOT EXISTS idx_votos_correo ON votos(correo);
CREATE INDEX IF NOT EXISTS idx_votos_empresa ON votos(empresa);
