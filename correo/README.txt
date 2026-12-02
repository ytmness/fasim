Plantilla y código del descargador de perfiles de correo (Apple).
En producción: /var/www/fasim-correo/
  public/     — páginas de descarga
  private/profiles/*.mobileconfig — perfiles REALES por persona (NO van en git)
  private/mapa.json — mapa correo→perfil (NO va en git; usar mapa.json.example)
Los .mobileconfig reales no se copian. Si hace falta una plantilla, se genera
sin datos de usuario (placeholders) al armar el repo.
