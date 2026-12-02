<?php
declare(strict_types=1);
require_once '/var/www/fasim-panel/lib/sidebar.php';
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
?>
<!DOCTYPE html>
<html lang="es-MX">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Confirmaciones en vivo | FASIM</title>
<meta name="description" content="Confirma tu asistencia al Congreso FASIM."><meta name="robots" content="noindex,nofollow">
<link rel="stylesheet" href="<?php echo fasim_panel_h(fasim_panel_sidebar_css_href()); ?>">
<style>

/* Integración con el sidebar fijo del panel */
.top .menu-toggle, .header .menu-toggle { border-color: rgba(255,255,255,.35); color: #fff; }
.header .menu-toggle { margin-right: 8px; }

@font-face{font-family:'Inter';src:url('/fonts/Inter-Light.woff2') format('woff2');font-weight:300;font-style:normal;font-display:swap}
@font-face{font-family:'Inter';src:url('/fonts/Inter-Regular.woff2') format('woff2');font-weight:400;font-style:normal;font-display:swap}
@font-face{font-family:'Inter';src:url('/fonts/Inter-Medium.woff2') format('woff2');font-weight:500;font-style:normal;font-display:swap}
@font-face{font-family:'Inter';src:url('/fonts/Inter-Bold.woff2') format('woff2');font-weight:700;font-style:normal;font-display:swap}
@font-face{font-family:'Inter';src:url('/fonts/Inter-Italic.woff2') format('woff2');font-weight:400;font-style:italic;font-display:swap}
/* Layout: retícula de 12 columnas a 1240px; secciones alternan blanco / hueso / carbón / rojo; el escudo FASIM aparece gigante y cortado en los bordes como gesto gráfico. */
:root{
  --rojo:#E11E2E;
  --rojo-osc:#B8121F;
  --rojo-hero:#EA3837;
  --rojo-escudo:#D72E2F;
  --carbon:#232424;
  --carbon-2:#2E2F2F;
  --gris:#595A5A;
  --gris-2:#828282;
  --hueso:#F3F3F2;
  --blanco:#FFFFFF;
  --tinta:#1B1C1C;
  --linea:rgba(35,36,36,.12);
  --linea-clara:rgba(255,255,255,.14);
  --texto-claro:#C9CACA;
  --sans:'Inter', 'Helvetica Neue', Arial, sans-serif;
  --maxw:1240px;
  --gutter:clamp(16px, 4vw, 40px);
  color-scheme: light;
}
*{box-sizing:border-box}
html{scroll-behavior:smooth}
@media (prefers-reduced-motion: reduce){html{scroll-behavior:auto}*{transition:none!important;animation:none!important}}
body{margin:0;background:var(--blanco);color:var(--tinta);font-family:var(--sans);font-size:17px;line-height:1.6;-webkit-font-smoothing:antialiased}
img,svg,video{display:block;max-width:100%}
a{color:inherit}
h1,h2,h3,h4{margin:0;line-height:1.05;letter-spacing:-.025em;text-wrap:balance;font-weight:700}
p{margin:0}
em{font-style:italic;font-weight:400}
.wrap{max-width:var(--maxw);margin-inline:auto;padding-inline:var(--gutter)}
.eyebrow{font-size:12px;font-weight:700;letter-spacing:.2em;text-transform:uppercase;color:var(--rojo);display:flex;align-items:center;gap:12px}
.eyebrow::before{content:"";width:28px;height:2px;background:currentColor;flex:none}
.on-dark .eyebrow{color:#FF5A66}
:focus-visible{outline:3px solid var(--rojo);outline-offset:3px}
.sr-only{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}

/* Botones */
.btn{display:inline-flex;align-items:center;gap:10px;font:700 15px/1 var(--sans);letter-spacing:.01em;padding:17px 26px;text-decoration:none;border:1.5px solid transparent;cursor:pointer;transition:background .2s, color .2s, border-color .2s}
.btn svg{width:18px;height:18px;transition:transform .2s}
.btn:hover svg{transform:translateX(4px)}
.btn-rojo{background:var(--rojo);color:var(--blanco)}
.btn-rojo:hover{background:var(--rojo-osc)}
.btn-linea{border-color:rgba(255,255,255,.6);color:var(--blanco);background:transparent}
.btn-linea:hover{background:var(--blanco);color:var(--tinta)}
.btn-linea-osc{border-color:var(--tinta);color:var(--tinta);background:transparent}
.btn-linea-osc:hover{background:var(--tinta);color:var(--blanco)}
.link{display:inline-flex;align-items:center;gap:8px;font-weight:700;font-size:14px;letter-spacing:.06em;text-transform:uppercase;text-decoration:none;color:var(--rojo)}
.link svg{width:16px;height:16px;transition:transform .2s}
.link:hover svg{transform:translateX(4px)}

/* Header */
.header{position:fixed;inset:0 0 auto 0;z-index:50;padding-top:env(safe-area-inset-top,0px);color:var(--blanco);--logo-map:var(--blanco);transition:background .3s, color .3s, box-shadow .3s}
.header.solid{background:var(--blanco);color:var(--gris);--logo-map:var(--rojo);box-shadow:0 1px 0 var(--linea)}
.nav{display:flex;align-items:center;justify-content:space-between;gap:24px;height:84px}
.nav .logo{display:block;width:176px;flex:none}
.nav .logo svg{width:100%;height:auto}
.menu{display:flex;align-items:center;gap:30px;list-style:none;margin:0;padding:0}
.menu a{text-decoration:none;font-size:14px;font-weight:500;letter-spacing:.01em;position:relative;padding-block:6px}
.header.solid .menu a{color:var(--tinta)}
.menu a::after{content:"";position:absolute;left:0;right:100%;bottom:0;height:2px;background:var(--rojo);transition:right .25s}
.menu a:hover::after{right:0}
.nav-cta{display:flex;align-items:center;gap:18px}
.nav-tel{font-size:14px;font-weight:500;text-decoration:none;white-space:nowrap}
.header.solid .nav-tel{color:var(--tinta)}
.nav-cta .btn{padding:13px 20px;font-size:14px}
.toggle{display:none;background:none;border:0;color:inherit;width:44px;height:44px;padding:10px;cursor:pointer}
.header.solid .toggle{color:var(--tinta)}
@media (max-width:1080px){.nav-tel{display:none}.menu{gap:22px}}
@media (max-width:920px){
  .toggle{display:block}
  .menu{position:absolute;top:100%;left:0;right:0;flex-direction:column;align-items:flex-start;gap:4px;background:var(--carbon);padding:16px var(--gutter) 28px;display:none}
  .menu.open{display:flex}
  .menu a,.header.solid .menu a{color:var(--blanco);font-size:18px;padding-block:10px}
  .nav-cta .btn{display:none}
}

/* Hero */
.hero{position:relative;min-height:clamp(600px, 92vh, 900px);display:flex;flex-direction:column;justify-content:center;color:var(--blanco);background:#303030;overflow:hidden;isolation:isolate}
.hero video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:-3}
.hero::before{content:"";position:absolute;inset:0;background:rgba(48,48,48,.70);z-index:-2}
.hero-yt{position:absolute;top:50%;left:50%;width:max(100%, 177.78vh, 177.78%);height:max(100%, 56.25vw);transform:translate(-50%,-50%);border:0;pointer-events:none;z-index:-3}
@media (prefers-reduced-motion: reduce){.hero-yt{display:none}}
.hero-inner{padding-top:110px;padding-bottom:90px;display:flex;flex-direction:column;align-items:flex-start;gap:0;width:100%}
.hero-copy{max-width:min(600px, 54%);display:flex;flex-direction:column;align-items:flex-start}
.hero-eyebrow{font-size:clamp(10px,.85vw,12px);font-weight:700;letter-spacing:.28em;text-transform:uppercase;color:var(--rojo-hero);line-height:1.6;max-width:36em;margin-bottom:clamp(20px,2.4vw,36px)}
.hero h1{font-size:clamp(2rem, 3.5vw, 3.5rem);line-height:1.08;letter-spacing:-.03em;font-weight:700;margin-bottom:clamp(20px,2.4vw,36px)}
.hero .lead{max-width:44ch;font-size:clamp(.95rem,1.05vw,1.05rem);line-height:1.5;color:var(--blanco);margin-bottom:clamp(28px,3.6vw,52px)}
.hero-ctas{display:flex;flex-wrap:wrap;gap:14px}
.hero .btn{border-radius:999px;text-transform:uppercase;letter-spacing:.2em;font-size:12px;padding:17px 30px;border-width:2px}
.hero .btn-linea{border-color:var(--blanco)}
.hero .btn-rojo{background:var(--rojo-hero)}
.hero .btn-rojo:hover{background:var(--rojo-escudo)}
/* Escudo rojo completo, centrado verticalmente y alineado al borde derecho de la retícula */
.hero-red{position:absolute;z-index:-1;height:clamp(280px, 52%, 460px);width:auto;aspect-ratio:164/177;top:54%;right:max(var(--gutter), calc((100% - var(--maxw)) / 2 + var(--gutter)));transform:translateY(-50%);color:var(--rojo-escudo);pointer-events:none}
.hero-red > svg{position:absolute;inset:0;width:100%;height:100%}
.hero-red-txt{position:absolute;inset:0;padding:0 16% 16% 18%;display:flex;flex-direction:column;justify-content:center;align-items:flex-start;gap:clamp(10px,1.3vw,18px);color:var(--blanco);--logo-map:var(--blanco)}
.hero-red-txt svg{width:clamp(34px,2.6vw,48px);height:auto;aspect-ratio:165/181}
.hero-red-txt p{font-size:clamp(1.5rem,2.3vw,2.4rem);line-height:1.02;font-weight:700;letter-spacing:-.03em}
@media (min-width:901px) and (max-width:1100px){.hero-copy{max-width:52%}.hero-red{height:clamp(280px,46%,420px)}}
@media (max-width:900px){
  .hero{min-height:100svh;justify-content:center}
  .hero-copy{max-width:100%}
  .hero-inner{padding-top:110px;padding-bottom:0}
  .hero-red{position:relative;right:auto;top:auto;transform:none;height:auto;width:min(250px,64%);align-self:center;margin:44px auto 56px}
  .hero-red-txt p{font-size:clamp(1.4rem,6vw,1.9rem)}
  .hero-red-txt svg{width:36px}
}

/* Cifras */
.cifras{position:relative;z-index:2;margin-top:-1px;background:var(--carbon)}
.cifras-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr))}
.cifra{padding:38px 32px;border-right:1px solid var(--linea-clara);color:var(--blanco);display:flex;flex-direction:column;gap:8px}
.cifra:last-child{background:var(--rojo);border-right:0}
.cifra .num{font-size:clamp(2.4rem,4vw,3.4rem);font-weight:700;letter-spacing:-.04em;line-height:1;font-variant-numeric:tabular-nums}
.cifra .num sup{font-size:.5em;font-weight:400;vertical-align:.7em;margin-left:2px}
.cifra .lbl{font-size:14px;color:var(--texto-claro);max-width:22ch}
.cifra:last-child .lbl{color:#FFE1E3}
@media (max-width:860px){.cifras-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.cifra:nth-child(2){border-right:0}.cifra:nth-child(-n+2){border-bottom:1px solid var(--linea-clara)}}
@media (max-width:420px){.cifra{padding:28px 18px}}

/* Secciones */
.sec{padding-block:clamp(72px, 10vw, 128px)}
.sec-hueso{background:var(--hueso)}
.sec-carbon{background:var(--carbon);color:var(--blanco)}
.sec-head{display:grid;grid-template-columns:minmax(0,1.15fr) minmax(0,.85fr);gap:clamp(24px,5vw,80px);align-items:end;margin-bottom:clamp(40px,6vw,72px)}
.sec-head h2{font-size:clamp(2.1rem,4.4vw,3.6rem);margin-top:18px}
.sec-head p{color:var(--gris);font-size:17px;max-width:46ch}
.sec-carbon .sec-head p{color:var(--texto-claro)}
@media (max-width:860px){.sec-head{grid-template-columns:1fr;align-items:start}}

/* Nosotros */
.nosotros{display:grid;grid-template-columns:minmax(0,.9fr) minmax(0,1.1fr);gap:clamp(40px,7vw,110px);align-items:center}
.foto-escudo{position:relative;aspect-ratio:164/177;max-width:520px;width:100%}
.foto-escudo .mask{position:absolute;inset:0;-webkit-mask:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='191 0 164 177' preserveAspectRatio='none'%3E%3Cpath d='M353.27,87.35l-5.23-85.85h-150.18l-5.23,85.85c-.29,4.83.12,9.66,1.23,14.36,2.66,11.23,9.74,32.29,27.34,47.24,22.21,18.86,45.66,24.8,50.13,25.8l1.62.36,1.62-.36c4.47-1,27.9-6.93,50.13-25.8,17.6-14.95,24.69-36.01,27.34-47.24,1.11-4.7,1.53-9.53,1.23-14.36Z'/%3E%3C/svg%3E") center/100% 100% no-repeat;mask:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='191 0 164 177' preserveAspectRatio='none'%3E%3Cpath d='M353.27,87.35l-5.23-85.85h-150.18l-5.23,85.85c-.29,4.83.12,9.66,1.23,14.36,2.66,11.23,9.74,32.29,27.34,47.24,22.21,18.86,45.66,24.8,50.13,25.8l1.62.36,1.62-.36c4.47-1,27.9-6.93,50.13-25.8,17.6-14.95,24.69-36.01,27.34-47.24,1.11-4.7,1.53-9.53,1.23-14.36Z'/%3E%3C/svg%3E") center/100% 100% no-repeat}
.foto-escudo .mask img{width:100%;height:100%;object-fit:cover;object-position:44% 40%}
.foto-escudo .marco{position:absolute;inset:0;transform:translate(22px,22px);color:var(--rojo);z-index:-1;width:100%;height:100%}
.foto-escudo .anio{position:absolute;left:-10px;bottom:12%;background:var(--carbon);color:var(--blanco);padding:18px 22px;display:flex;flex-direction:column;gap:2px}
.foto-escudo .anio b{font-size:44px;line-height:1;letter-spacing:-.04em}
.foto-escudo .anio span{font-size:12px;letter-spacing:.14em;text-transform:uppercase;color:var(--texto-claro)}
.nosotros-txt{display:flex;flex-direction:column;gap:22px;min-width:0}
.nosotros-txt h2{font-size:clamp(2.4rem,5vw,4.2rem)}
.nosotros-txt > p{color:var(--gris);max-width:60ch}
.mv{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:32px;border-top:1px solid var(--linea);padding-top:28px;margin-top:8px}
.mv h3{font-size:13px;letter-spacing:.16em;text-transform:uppercase;font-weight:700;margin-bottom:10px}
.mv p{font-size:15px;color:var(--gris)}
.cita-roja{font-size:20px;line-height:1.35;color:var(--rojo);font-weight:700;max-width:40ch}
.cita-roja em{font-weight:400}
@media (max-width:860px){.nosotros{grid-template-columns:1fr}.foto-escudo{max-width:400px;width:calc(100% - 24px);margin-inline:0 24px}.foto-escudo .marco{transform:translate(14px,14px)}.mv{grid-template-columns:1fr}}

/* Por qué */
.porque{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));border-top:1px solid var(--linea-clara)}
.pq{padding:40px 36px 8px 0;display:flex;flex-direction:column;gap:16px;min-width:0}
.pq + .pq{padding-left:36px;border-left:1px solid var(--linea-clara)}
.pq svg{width:34px;height:auto;color:var(--rojo)}
.pq h3{font-size:22px;line-height:1.2;letter-spacing:-.015em;font-weight:700}
.pq p{color:var(--texto-claro);font-size:15px}
@media (max-width:860px){.porque{grid-template-columns:1fr}.pq,.pq + .pq{padding:32px 0;border-left:0;border-bottom:1px solid var(--linea-clara)}}

/* Servicios */
.servicios{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:clamp(20px,3vw,36px)}
.srv{display:flex;flex-direction:column;gap:18px;padding:40px 34px;background:var(--blanco);border:1px solid var(--linea);transition:border-color .2s, transform .2s}
.srv:hover{border-color:var(--rojo);transform:translateY(-4px)}
.ico{width:64px;height:64px;border-radius:50%;background:var(--carbon);color:var(--blanco);display:grid;place-items:center;flex:none}
.ico svg{width:28px;height:28px}
.srv h3{font-size:24px;letter-spacing:-.02em}
.srv p{color:var(--gris);font-size:15px;flex:1}
@media (max-width:860px){.servicios{grid-template-columns:1fr}}

/* Banda derecho */
.banda{position:relative;min-height:560px;display:flex;align-items:flex-end;overflow:hidden;isolation:isolate;color:var(--blanco)}
.banda img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:50% 30%;z-index:-2}
.banda::after{content:"";position:absolute;inset:0;background:linear-gradient(90deg, rgba(27,28,28,.55), rgba(27,28,28,0) 60%);z-index:-1}
.banda .wrap{width:100%;padding-block:64px}
.escudo-txt{position:relative;width:min(440px,100%);aspect-ratio:164/177;display:flex;flex-direction:column;justify-content:flex-start;padding:clamp(48px,9vw,74px) clamp(36px,7vw,58px) 0}
.escudo-txt svg{position:absolute;inset:0;width:100%;height:100%;color:var(--rojo);z-index:-1}
.escudo-txt p{font-size:clamp(1.6rem,3vw,2.3rem);line-height:1.08;letter-spacing:-.03em;font-weight:300}
.escudo-txt p strong{display:block;font-weight:700;font-style:italic}
.escudo-txt small{display:block;margin-top:18px;font-size:11px;letter-spacing:.18em;text-transform:uppercase;font-weight:700}

/* Capacitación */
.capa{display:grid;grid-template-columns:minmax(0,.9fr) minmax(0,1.1fr);gap:clamp(40px,7vw,110px);align-items:start}
.capa-head{position:sticky;top:120px;display:flex;flex-direction:column;gap:22px}
.capa-head h2{font-size:clamp(2.1rem,4.2vw,3.4rem)}
.capa-head p{color:var(--texto-claro);max-width:44ch}
.periodo{display:inline-flex;align-self:flex-start;gap:10px;align-items:baseline;border:1px solid var(--linea-clara);padding:12px 18px;font-size:13px;letter-spacing:.12em;text-transform:uppercase;color:var(--texto-claro)}
.capa-foto{width:100%;aspect-ratio:3/2;object-fit:cover;margin-top:12px}
.periodo b{color:var(--blanco);font-size:18px;letter-spacing:0}
.modulos{list-style:none;margin:0;padding:0;border-top:1px solid var(--linea-clara);counter-reset:m}
.modulos li{display:grid;grid-template-columns:64px minmax(0,1fr);gap:20px;padding:24px 0;border-bottom:1px solid var(--linea-clara);counter-increment:m}
.modulos li::before{content:counter(m, decimal-leading-zero);font-size:22px;font-weight:400;font-style:italic;color:#FF5A66;font-variant-numeric:tabular-nums;line-height:1.3}
.modulos h3{font-size:18px;letter-spacing:-.01em;font-weight:700;line-height:1.3;margin-bottom:4px}
.modulos p{font-size:14.5px;color:var(--texto-claro)}
@media (max-width:860px){.capa{grid-template-columns:1fr}.capa-head{position:static}.modulos li{grid-template-columns:48px minmax(0,1fr)}}

/* Beneficios */
.beneficios{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));border-top:1px solid var(--linea);border-left:1px solid var(--linea)}
.ben{padding:34px 28px;border-right:1px solid var(--linea);border-bottom:1px solid var(--linea);display:flex;flex-direction:column;gap:12px;background:var(--blanco);transition:background .2s,color .2s}
.ben svg{width:30px;height:30px;color:var(--rojo);margin-bottom:6px}
.ben h3{font-size:17px;font-weight:700;letter-spacing:-.01em}
.ben p{font-size:14px;color:var(--gris)}
.ben:hover{background:var(--rojo);color:var(--blanco)}
.ben:hover svg,.ben:hover p{color:var(--blanco)}
@media (max-width:960px){.beneficios{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media (max-width:480px){.beneficios{grid-template-columns:1fr}}

/* Líder */
.lider{display:grid;grid-template-columns:minmax(0,.8fr) minmax(0,1.2fr);gap:clamp(40px,7vw,110px);align-items:center}
.lider-foto{margin:0;aspect-ratio:4/5;max-width:440px;width:100%;position:relative}
.lider-foto img{width:100%;height:100%;object-fit:cover;object-position:50% 50%}
.lider-foto figcaption{position:absolute;left:0;bottom:0;background:var(--rojo);color:var(--blanco);font-size:11px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;padding:10px 14px}
.lider-foto::before{content:"";position:absolute;z-index:1;left:-14px;top:-14px;width:72px;height:72px;border-left:4px solid var(--rojo);border-top:4px solid var(--rojo)}
.lider-txt{display:flex;flex-direction:column;gap:22px;min-width:0}
.lider-txt blockquote{margin:0;font-size:clamp(1.6rem,3vw,2.4rem);line-height:1.15;letter-spacing:-.025em;font-weight:700}
.lider-txt blockquote em{font-weight:400}
.firma b{display:block;font-size:17px}
.firma span{font-size:14px;color:var(--gris)}
.lider-txt ul{list-style:none;margin:0;padding:0;border-top:1px solid var(--linea)}
.lider-txt li{padding:14px 0 14px 28px;border-bottom:1px solid var(--linea);font-size:15px;color:var(--gris);position:relative}
.lider-txt li::before{content:"";position:absolute;left:0;top:23px;width:12px;height:2px;background:var(--rojo)}
@media (max-width:860px){.lider{grid-template-columns:1fr}.lider-foto{max-width:340px;margin-left:14px}}

/* Galería */
.galeria{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));grid-auto-rows:clamp(150px,17vw,230px);gap:12px}
.galeria figure{margin:0;position:relative;overflow:hidden;background:var(--carbon)}
.galeria .g1{grid-column:span 2;grid-row:span 2}
.galeria .g2{grid-column:span 2}
.galeria img{width:100%;height:100%;object-fit:cover;transition:transform .6s}
.galeria figure:hover img{transform:scale(1.04)}
.galeria figcaption{position:absolute;left:0;bottom:0;background:var(--carbon);color:var(--blanco);font-size:11px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;padding:9px 12px;max-width:calc(100% - 24px)}
@media (max-width:760px){.galeria{grid-template-columns:repeat(2,minmax(0,1fr));grid-auto-rows:170px}.galeria .g1{grid-column:span 2;grid-row:span 1}}
@media (max-width:420px){.galeria{grid-template-columns:1fr;grid-auto-rows:210px}.galeria .g1,.galeria .g2{grid-column:auto}}

/* Empresas */
.logos{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:1px;background:var(--linea);border:1px solid var(--linea)}
.logo-cell{background:var(--hueso);min-height:110px;display:grid;place-items:center;padding:22px 18px}
.logo-cell img{width:auto;height:auto;max-width:min(150px,80%);max-height:46px;filter:grayscale(1);opacity:.7;transition:filter .3s, opacity .3s}
.logo-cell:hover img{filter:none;opacity:1}
@media (max-width:860px){.logos{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media (max-width:480px){.logos{grid-template-columns:repeat(2,minmax(0,1fr))}}

/* Testimonio */
.testimonio{background:var(--rojo);color:var(--blanco);padding-block:clamp(64px,9vw,110px);position:relative;overflow:hidden}
.testimonio .wrap{display:grid;grid-template-columns:auto minmax(0,1fr);gap:clamp(24px,5vw,64px);align-items:start}
.testimonio .comillas{font-size:clamp(7rem,14vw,12rem);line-height:.7;font-weight:700;opacity:.35;font-style:italic}
.testimonio blockquote{margin:0 0 22px;font-size:clamp(1.5rem,3.2vw,2.6rem);line-height:1.18;letter-spacing:-.025em;font-weight:300}
.testimonio blockquote strong{font-weight:700}
.testimonio cite{font-style:normal;font-size:14px;letter-spacing:.14em;text-transform:uppercase;font-weight:700}
.testimonio cite span{opacity:.75;font-weight:400}

/* CTA */
.cta{position:relative;overflow:hidden;isolation:isolate}
.cta-escudo{position:absolute;right:-6%;top:50%;transform:translateY(-50%);height:135%;width:auto;aspect-ratio:164/177;color:var(--rojo);opacity:.95;z-index:-1}
.cta-inner{max-width:680px;display:flex;flex-direction:column;gap:26px}
.cta h2{font-size:clamp(2.6rem,6vw,5rem);letter-spacing:-.04em}
.cta p{color:var(--texto-claro);max-width:52ch}
.cta .hero-ctas{justify-content:flex-start}
@media (max-width:860px){.cta-escudo{opacity:.25;right:-30%}}

/* Contacto */
.contacto{display:grid;grid-template-columns:minmax(0,.85fr) minmax(0,1.15fr);gap:clamp(40px,7vw,100px)}
.datos{display:flex;flex-direction:column;gap:0;border-top:1px solid var(--linea)}
.dato{padding:22px 0;border-bottom:1px solid var(--linea);display:grid;grid-template-columns:44px minmax(0,1fr);gap:16px}
.dato svg{width:22px;height:22px;color:var(--rojo);margin-top:3px}
.dato h3{font-size:12px;letter-spacing:.16em;text-transform:uppercase;font-weight:700;margin-bottom:6px;color:var(--gris)}
.dato p,.dato a{font-size:16px;color:var(--tinta);text-decoration:none}
.dato a:hover{color:var(--rojo)}
.form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px 20px;background:var(--hueso);padding:clamp(24px,4vw,44px)}
.campo{display:flex;flex-direction:column;gap:8px;min-width:0}
.campo.full{grid-column:1/-1}
.campo label{font-size:12px;letter-spacing:.14em;text-transform:uppercase;font-weight:700;color:var(--gris)}
.campo input,.campo select,.campo textarea{font:400 16px/1.4 var(--sans);color:var(--tinta);background:var(--blanco);border:1px solid var(--linea);border-radius:0;padding:14px 16px;width:100%}
.campo input:focus,.campo select:focus,.campo textarea:focus{outline:none;border-color:var(--rojo);box-shadow:0 0 0 3px rgba(225,30,46,.15)}
.campo textarea{min-height:130px;resize:vertical}
.form-pie{grid-column:1/-1;display:flex;flex-wrap:wrap;gap:18px;align-items:center;justify-content:space-between}
.form-pie small{font-size:13px;color:var(--gris);max-width:42ch}
.form-ok{grid-column:1/-1;background:var(--carbon);color:var(--blanco);padding:16px 18px;font-size:15px}
@media (max-width:860px){.contacto{grid-template-columns:1fr}}
@media (max-width:560px){.form{grid-template-columns:1fr}}

/* Foto final */
.foto-final{position:relative;height:clamp(320px,46vw,680px);overflow:hidden;background:var(--carbon)}
.foto-final img{width:100%;height:100%;object-fit:cover;object-position:50% 45%}
.foto-final::after{content:"";position:absolute;inset:auto 0 0 0;height:30%;background:linear-gradient(to bottom, rgba(27,28,28,0), var(--tinta));pointer-events:none}

/* Facebook (publicaciones recientes) */
.instagram{background:var(--tinta);color:var(--blanco);padding-block:clamp(56px,7vw,96px)}
.instagram .eyebrow{color:#FF5A66}
.ig-head{display:flex;justify-content:space-between;align-items:flex-end;gap:24px;flex-wrap:wrap;margin-bottom:clamp(28px,4vw,44px)}
.ig-head h2{font-size:clamp(2rem,4vw,3.2rem);margin-top:14px}
.ig-btn{border-radius:999px;text-transform:uppercase;letter-spacing:.16em;font-size:12px;padding:16px 26px}
.ig-grid{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:10px}
.ig-grid a{display:block;aspect-ratio:4/5;overflow:hidden;background:var(--carbon)}
.ig-grid img{width:100%;height:100%;object-fit:cover;transition:transform .5s, opacity .3s}
.ig-grid a:hover img{transform:scale(1.05);opacity:.85}
@media (max-width:960px){.ig-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media (max-width:480px){.ig-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}

/* Footer */
.footer{background:var(--tinta);color:var(--texto-claro);padding-block:72px 32px;font-size:14px;--logo-map:var(--blanco)}
.foot-grid{display:grid;grid-template-columns:minmax(0,1.5fr) repeat(3,minmax(0,1fr));gap:40px}
.foot-logo{width:200px;color:var(--blanco);margin-bottom:20px}
.foot-grid h4{color:var(--blanco);font-size:12px;letter-spacing:.16em;text-transform:uppercase;font-weight:700;margin-bottom:16px}
.foot-grid ul{list-style:none;margin:0;padding:0;display:grid;gap:10px}
.foot-grid a{text-decoration:none}
.foot-grid a:hover{color:var(--blanco)}
.lema{color:var(--blanco);font-size:20px;font-weight:700;letter-spacing:-.02em;margin-bottom:10px}
.lema em{font-weight:400}
.foot-bottom{margin-top:56px;padding-top:24px;border-top:1px solid var(--linea-clara);display:flex;justify-content:space-between;flex-wrap:wrap;gap:12px;font-size:13px;color:var(--gris-2)}
@media (max-width:860px){.foot-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.foot-grid > div:first-child{grid-column:1/-1}}
</style>
<style>
.conf{padding-block:150px 90px;background:var(--hueso);min-height:70vh}
.conf .card{max-width:640px;margin:0 auto;background:var(--blanco);border-radius:6px;box-shadow:0 10px 40px rgba(0,0,0,.08);overflow:hidden}
.conf .card-top{background:var(--carbon);color:var(--blanco);padding:36px 40px}
.conf .kicker{color:var(--rojo-hero);font-weight:700;letter-spacing:.12em;text-transform:uppercase;font-size:13px;margin:0 0 10px}
.conf h1{font-size:clamp(28px,4vw,40px);line-height:1.1;margin:0 0 14px;font-weight:700}
.conf .fecha{color:var(--texto-claro);font-size:17px;margin:0}
.conf .flyer{display:block;width:100%;height:auto}
.conf form{padding:36px 40px 40px}
.conf fieldset{border:0;padding:0;margin:0 0 26px}
.conf legend{font-weight:700;font-size:20px;color:var(--tinta);margin-bottom:16px}
.conf .opts{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.conf .opt input{position:absolute;opacity:0}
.conf .opt span{display:block;text-align:center;padding:18px;border:2px solid var(--linea);border-radius:6px;font-weight:600;font-size:18px;cursor:pointer;transition:.2s}
.conf .opt input:checked+span{border-color:var(--rojo);background:var(--rojo);color:#fff}
.conf .opt input:focus-visible+span{outline:3px solid var(--rojo-osc);outline-offset:2px}
.conf button{width:100%;font-size:17px;padding:16px;border:0;cursor:pointer}
.conf button[disabled]{opacity:.6;cursor:wait}
.conf .msg{margin-top:18px;padding:14px 16px;border-radius:6px;background:var(--hueso);color:var(--tinta)}
.conf .msg.err{background:#fde8ea;color:var(--rojo-osc)}
.conf .done{padding:48px 40px;text-align:center}
.conf .done h2{font-size:28px;margin:0 0 10px;color:var(--tinta)}
@media(max-width:560px){.conf .card-top,.conf form,.conf .done{padding-left:22px;padding-right:22px}}
</style><style>
.pan{padding-block:120px 70px;background:var(--hueso);min-height:80vh}
.pan h1{font-size:clamp(26px,3.5vw,38px);margin:0 0 6px;color:var(--tinta)}
.pan .sub{color:var(--gris);margin:0 0 22px;font-size:14px}
.pan .live{display:inline-block;width:9px;height:9px;border-radius:50%;background:#1aa251;margin-right:6px;animation:pl 1.6s infinite}
.pan .live.off{background:var(--rojo);animation:none}
@keyframes pl{50%{opacity:.3}}
.cnt{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:20px}
.cnt div{background:var(--blanco);border-radius:6px;padding:16px 18px;box-shadow:0 2px 10px rgba(0,0,0,.05)}
.cnt b{display:block;font-size:30px;color:var(--tinta)} .cnt span{font-size:13px;color:var(--gris);text-transform:uppercase;letter-spacing:.08em}
.cnt .si b{color:#1a7f45} .cnt .no b{color:var(--rojo)} .cnt .pe b{color:#a06a00}
@media(max-width:640px){.cnt{grid-template-columns:repeat(2,1fr)}}
.bar{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:12px}
.tabs{display:flex;background:var(--blanco);border-radius:6px;padding:4px;gap:4px}
.tabs button,.fil button{border:0;background:none;padding:9px 14px;border-radius:4px;font:600 14px var(--sans);cursor:pointer;color:var(--gris)}
.tabs button.on{background:var(--carbon);color:#fff}
.fil{display:flex;background:var(--blanco);border-radius:6px;padding:4px;gap:4px}
.fil button.on{background:var(--rojo);color:#fff}
.bar input{flex:1;min-width:180px;padding:11px 14px;border:1px solid var(--linea);border-radius:6px;font:15px var(--sans)}
.bar .btn{white-space:nowrap}
.grid{background:var(--blanco);border-radius:6px;overflow:auto;box-shadow:0 2px 10px rgba(0,0,0,.05);max-height:65vh}
table{border-collapse:collapse;width:100%;font-size:14px;min-width:640px}
th{position:sticky;top:0;background:var(--carbon);color:#fff;text-align:left;padding:11px 12px;font-weight:600;cursor:pointer;user-select:none;white-space:nowrap}
th:first-child,td:first-child{width:44px;text-align:right;color:#999;background:#fafafa}
th:first-child{background:#3a3b3b;color:#bbb;cursor:default}
th .ar{opacity:.5;font-size:11px;margin-left:4px} th.s .ar{opacity:1}
td{padding:9px 12px;border-bottom:1px solid var(--linea);border-right:1px solid var(--linea);white-space:nowrap}
tr:hover td{background:#fff7f7}
.pill{display:inline-block;padding:2px 10px;border-radius:20px;font-weight:600;font-size:13px}
.pill.si{background:#e3f5ea;color:#1a7f45}.pill.no{background:#fde8ea;color:var(--rojo-osc)}.pill.pe{background:#fff1d1;color:#8a5a00}.nota{color:var(--rojo-osc);font-weight:600;font-size:12px}
tr.nuevo td{animation:nv 6s ease-out}
@keyframes nv{0%,40%{background:#fff3b0}100%{background:transparent}}
.vacio{padding:30px;text-align:center;color:var(--gris)}
@media(max-width:640px){.cnt b{font-size:24px}.bar .btn{width:100%;text-align:center}}
.ntop{position:relative;display:flex;gap:8px;align-items:center;margin-left:auto}
.campana{position:relative;border:0;background:var(--blanco);border-radius:6px;padding:9px 12px;cursor:pointer;font-size:18px;line-height:1;box-shadow:0 2px 10px rgba(0,0,0,.05)}
.campana .bd{position:absolute;top:-6px;right:-6px;background:var(--rojo);color:#fff;border-radius:10px;font:700 11px var(--sans);padding:2px 6px;min-width:18px;text-align:center}
.campana .bd[hidden]{display:none}
.nbtn{border:0;background:var(--blanco);border-radius:6px;padding:9px 12px;cursor:pointer;font:600 13px var(--sans);color:var(--gris);box-shadow:0 2px 10px rgba(0,0,0,.05)}
.npanel{background:var(--blanco);border-radius:6px;box-shadow:0 2px 10px rgba(0,0,0,.05);margin-bottom:14px;max-height:60vh;overflow:auto}
.npanel .nh{display:flex;justify-content:space-between;align-items:center;padding:12px 16px;border-bottom:1px solid var(--linea);position:sticky;top:0;background:var(--blanco)}
.npanel .nh b{font-size:16px;color:var(--tinta)} .npanel .nh button{border:0;background:none;color:var(--rojo);font:600 13px var(--sans);cursor:pointer}
.nit{display:flex;gap:10px;align-items:flex-start;padding:11px 16px;border-bottom:1px solid var(--linea);cursor:pointer;font-size:14px}
.nit.nl{background:#fff8e6} .nit.nl::before{content:'';flex:0 0 8px;height:8px;border-radius:50%;background:var(--rojo);margin-top:6px}
.nit .nt{flex:1} .nit small{display:block;color:var(--gris);font-size:12px;margin-top:2px} .nit .cb{color:#8a5a00;font-size:12px;font-weight:600}
.toasts{position:fixed;right:18px;bottom:18px;z-index:9999;display:flex;flex-direction:column;gap:10px;max-width:340px}
.toast{background:var(--carbon);color:#fff;border-radius:6px;padding:12px 16px;box-shadow:0 8px 30px rgba(0,0,0,.25);font-size:14px;animation:tin .3s ease-out;cursor:pointer}
.toast .pill{margin-left:6px}
@keyframes tin{from{transform:translateY(20px);opacity:0}}
</style></head>
<body>


<?php fasim_panel_shell_open('conf'); ?>
<header class="header solid" id="header">
  <button type="button" class="menu-toggle" id="menuBtn" aria-label="Abrir menú">☰</button>
<div class="wrap nav">
    <a class="logo" href="/" aria-label="FASIM, ir al inicio"><svg viewBox="0 0 672.98 212.56" role="img" aria-hidden="true"><use href="#logo-fasim"/></svg></a>
    <ul class="menu" id="menu">
      <li><a href="/#nosotros">Nosotros</a></li>
      <li><a href="/#servicios">Servicios</a></li>
      <li><a href="/#capacitacion">Capacitación</a></li>
      <li><a href="/#beneficios">Beneficios</a></li>
      <li><a href="/#empresas">Empresas</a></li>
      <li><a href="/#contacto">Contacto</a></li>
    </ul>
    <div class="nav-cta">
      <a class="nav-tel" href="tel:+528110984818">81 1098 4818</a>
      <a class="btn btn-rojo" href="/#afiliate">Afíliate</a>
      <button class="toggle" id="toggle" aria-label="Abrir menú" aria-expanded="false" aria-controls="menu">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M3 7h18M3 12h18M3 17h18"/></svg>
      </button>
    </div>
  </div>
</header><main class="pan"><div class="wrap">
<h1>Confirmaciones del Congreso</h1>
<p class="sub"><span class="live" id="live"></span><span id="estado">Conectando...</span></p>
<div class="cnt"><div><span>Invitados</span><b id="cT">–</b></div><div class="si"><span>Sí</span><b id="cS">–</b></div><div class="no"><span>No</span><b id="cN">–</b></div><div class="pe"><span>Pendientes</span><b id="cP">–</b></div></div>
<div class="bar">
 <div class="tabs"><button class="on" data-v="conf">Confirmaciones</button><button data-v="hist">Historial</button></div>
 <div class="fil"><button class="on" data-f="">Todas</button><button data-f="Si">Sí</button><button data-f="No">No</button><button data-f="Pendiente">Pendiente</button></div>
 <input id="q" type="search" placeholder="Buscar nombre, id, correo...">
 <a class="btn btn-rojo" href="/confirmaciones.xlsx">Descargar Excel</a>
 <div class="ntop"><button class="nbtn" id="nSon" type="button" title="Sonido de avisos">🔊 Sonido</button><button class="nbtn" id="nAct" type="button" hidden>Activar avisos</button><button class="campana" id="nCamp" type="button" aria-label="Notificaciones">🔔<span class="bd" id="nBd" hidden>0</span></button></div>
</div>
<div class="npanel" id="nPan" hidden><div class="nh"><b>Notificaciones</b><button id="nTodas" type="button">Marcar todas como leídas</button></div><div id="nLis"></div></div>
<div class="grid"><table><thead><tr id="hd"></tr></thead><tbody id="tb"></tbody></table><div class="vacio" id="vacio" hidden>Sin resultados</div></div>
</div></main>
<script>(function(){
var data=[],conf=[],vista='conf',fil='',q='',sk='nombre',sd=1,vistos=null,nuevos={};
var cols={conf:[['invitado','Id'],['nombre','Nombre'],['correo','Correo'],['respuesta','Estado'],['fecha','Fecha y hora (Monterrey)'],['veces','Veces'],['nota','Nota']],
 hist:[['fecha','Fecha y hora (Monterrey)'],['invitado','Id'],['nombre','Nombre'],['respuesta','Respuesta'],['nota','Nota'],['pagina','Página'],['id','ID envío']]};
function $(i){return document.getElementById(i)}
function esc(s){return String(s).replace(/[&<>"]/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]})}
function filas(){
 var r;
 if(vista==='conf')r=conf.slice();
 else r=data.slice();
 return r;
}
function norm(v){return(v||'').replace('Si','Sí')}
function pintar(){
 var base=filas(),S=0,N=0,P=0,L=0;conf.forEach(function(e){if(e.nota)return;L++;if(e.respuesta==='Si')S++;else if(e.respuesta==='No')N++;else if(e.respuesta==='Pendiente')P++});
 $('cT').textContent=L;$('cS').textContent=S;$('cN').textContent=N;$('cP').textContent=P;
 var r=base.filter(function(e){return(!fil||e.respuesta===fil)&&(!q||[e.fecha,e.invitado,e.nombre,e.correo,norm(e.respuesta),e.nota,e.pagina,e.id].join(' ').toLowerCase().indexOf(q)>=0)});
 r.sort(function(a,b){var x=a[sk],y=b[sk];var nx=parseFloat(x),ny=parseFloat(y);if(!isNaN(nx)&&!isNaN(ny)&&sk!=='fecha'){x=nx;y=ny}else{x=String(x);y=String(y)}return(x<y?-1:x>y?1:0)*sd});
 var C=cols[vista];
 $('hd').innerHTML='<th>#</th>'+C.map(function(c){return'<th data-k="'+c[0]+'"'+(c[0]===sk?' class="s"':'')+'>'+c[1]+'<span class="ar">'+(c[0]===sk?(sd>0?'▲':'▼'):'↕')+'</span></th>'}).join('');
 $('tb').innerHTML=r.map(function(e,i){return'<tr'+(nuevos[e.id]?' class="nuevo"':'')+'><td>'+(i+1)+'</td>'+C.map(function(c){var v=e[c[0]];
   if(c[0]==='respuesta')v='<span class="pill '+(v==='Si'?'si':v==='No'?'no':'pe')+'">'+esc(norm(v))+'</span>';else if(c[0]==='nota')v=v?'<span class="nota">'+esc(v)+'</span>':'';else v=esc(v==null?'':v);return'<td>'+v+'</td>'}).join('')+'</tr>'}).join('');
 $('vacio').hidden=r.length>0;
}
$('hd').addEventListener('click',function(e){var t=e.target.closest('th');if(!t||!t.dataset.k)return;if(sk===t.dataset.k)sd=-sd;else{sk=t.dataset.k;sd=1}pintar()});
document.querySelectorAll('.tabs button').forEach(function(b){b.onclick=function(){document.querySelectorAll('.tabs button').forEach(function(x){x.classList.remove('on')});b.classList.add('on');vista=b.dataset.v;if(!cols[vista].some(function(c){return c[0]===sk})){sk=vista==='conf'?'nombre':'fecha';sd=vista==='conf'?1:-1}pintar()}});
document.querySelectorAll('.fil button').forEach(function(b){b.onclick=function(){document.querySelectorAll('.fil button').forEach(function(x){x.classList.remove('on')});b.classList.add('on');fil=b.dataset.f;pintar()}});
$('q').addEventListener('input',function(){q=this.value.trim().toLowerCase();pintar()});
function cargar(){fetch('datos.json',{cache:'no-store',credentials:'same-origin'}).then(function(r){if(!r.ok)throw r.status;return r.json()}).then(function(j){
  nuevos={};var ids={};j.envios.forEach(function(e){ids[e.id]=1;if(vistos&&!vistos[e.id])nuevos[e.id]=1});
  var n=Object.keys(nuevos).length;vistos=ids;data=j.envios;conf=j.confirmaciones||[];pintar();if(window.fasimNotif)try{window.fasimNotif(j)}catch(x){}
  $('live').className='live';$('estado').textContent='En vivo, se actualiza cada 10 s. Última actualización: '+j.generado+(n?' · '+n+' nueva(s)':'');
 }).catch(function(){$('live').className='live off';$('estado').textContent='Sin conexión, reintentando...'})}
cargar();setInterval(cargar,10000);
})();</script>
<script>(function(){
var LS=window.localStorage,K='fasimNotif_',leidas={},prev=null,mute=false,unread=0,titulo=document.title;
try{leidas=JSON.parse(LS.getItem(K+'leidas')||'{}')||{};mute=LS.getItem(K+'mute')==='1'}catch(e){}
function $(i){return document.getElementById(i)}
function esc(s){return String(s==null?'':s).replace(/[&<>"]/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]})}
function txt(v){return v==='Si'?'Sí':v}
function pill(v){return'<span class="pill '+(v==='Si'?'si':v==='No'?'no':'pe')+'">'+esc(txt(v))+'</span>'}
function guardar(){try{LS.setItem(K+'leidas',JSON.stringify(leidas))}catch(e){}}
function son(){$('nSon').textContent=mute?'🔇 Silenciado':'🔊 Sonido'}
function beep(){if(mute)return;try{var C=window.AudioContext||window.webkitAudioContext;if(!C)return;var a=new C(),o=a.createOscillator(),g=a.createGain();o.type='sine';o.frequency.value=880;g.gain.setValueAtTime(.15,a.currentTime);g.gain.exponentialRampToValueAtTime(.001,a.currentTime+.35);o.connect(g);g.connect(a.destination);o.start();o.stop(a.currentTime+.35);o.onended=function(){a.close()}}catch(e){}}
function actBtn(){var b=$('nAct');b.hidden=!('Notification' in window)||Notification.permission==='granted'||Notification.permission==='denied'}
function items(env){var ult={},out=[];env.slice().sort(function(a,b){return a.id-b.id}).forEach(function(e){var k=e.invitado||('sin-'+e.id),p=ult[k];
  out.push({id:e.id,nombre:e.nombre||'(sin nombre)',inv:e.invitado,resp:e.respuesta,fecha:e.fecha,cambio:p?(p!==e.respuesta?'cambió de '+txt(p)+' a '+txt(e.respuesta):'respondió de nuevo ('+txt(e.respuesta)+')'):''});ult[k]=e.respuesta});
 return out.reverse()}
var lista=[];
function pintar(){unread=0;lista.forEach(function(n){if(!leidas[n.id])unread++});
 $('nBd').hidden=!unread;$('nBd').textContent=unread>99?'99+':unread;document.title=(unread?'('+unread+') ':'')+titulo;
 $('nLis').innerHTML=lista.slice(0,50).map(function(n){return'<div class="nit'+(leidas[n.id]?'':' nl')+'" data-id="'+n.id+'"><div class="nt"><b>'+esc(n.nombre)+'</b> '+pill(n.resp)+(n.cambio?' <span class="cb">'+esc(n.cambio)+'</span>':'')+'<small>Id '+esc(n.inv||'sin id')+' · '+esc(n.fecha)+' · envío #'+n.id+'</small></div></div>'}).join('')||'<div class="vacio">Sin notificaciones</div>'}
function toast(n){var t=document.createElement('div');t.className='toast';t.innerHTML='<b>Nueva respuesta:</b> '+esc(n.nombre)+pill(n.resp)+(n.cambio?'<br><small>'+esc(n.cambio)+'</small>':'');t.onclick=function(){t.remove();$('nPan').hidden=false};$('nToasts').appendChild(t);setTimeout(function(){t.remove()},8000)}
function aviso(n){try{if('Notification' in window&&Notification.permission==='granted'){var x=new Notification('FASIM: nueva confirmación',{body:n.nombre+' (id '+(n.inv||'sin id')+'): '+txt(n.resp)+(n.cambio?' · '+n.cambio:''),tag:'fasim-'+n.id});x.onclick=function(){window.focus();$('nPan').hidden=false;x.close()}}}catch(e){}}
window.fasimNotif=function(j){var env=j.envios||[];lista=items(env);
 if(LS.getItem(K+'init')!=='1'){env.forEach(function(e){leidas[e.id]=1});guardar();try{LS.setItem(K+'init','1')}catch(e){}}
 if(prev){var nv=lista.filter(function(n){return!prev[n.id]&&!leidas[n.id]}).reverse();if(nv.length){nv.slice(-5).forEach(function(n){toast(n);aviso(n)});beep()}}
 prev={};env.forEach(function(e){prev[e.id]=1});pintar()};
var d=document.createElement('div');d.className='toasts';d.id='nToasts';document.body.appendChild(d);
$('nCamp').onclick=function(){$('nPan').hidden=!$('nPan').hidden};
$('nTodas').onclick=function(){lista.forEach(function(n){leidas[n.id]=1});guardar();pintar()};
$('nLis').onclick=function(e){var it=e.target.closest('.nit');if(!it)return;leidas[it.dataset.id]=1;guardar();pintar()};
$('nSon').onclick=function(){mute=!mute;try{LS.setItem(K+'mute',mute?'1':'0')}catch(e){}son();if(!mute)beep()};
$('nAct').onclick=function(){if(!('Notification' in window))return;Notification.requestPermission().then(function(){actBtn();aviso({nombre:'Avisos activados',inv:'-',resp:'Si',cambio:''})})};
son();actBtn();
})();</script><footer class="footer">
  <div class="wrap">
    <div class="foot-grid">
      <div>
        <svg class="foot-logo" viewBox="0 0 672.98 212.56" role="img" aria-label="FASIM"><use href="#logo-fasim"/></svg>
        <p class="lema">Junto a tu <em>esfuerzo.</em></p>
        <p style="max-width:34ch">Por la integración y superación de los trabajadores. Federación Autónoma del Sindicalismo Independiente en México, desde 1969.</p>
      </div>
      <div><h4>FASIM</h4><ul><li><a href="/#nosotros">Quiénes somos</a></li><li><a href="/#empresas">Empresas afiliadas</a></li><li><a href="/#">Comité ejecutivo</a></li><li><a href="/#">Sindicatos</a></li></ul></div>
      <div><h4>Servicios</h4><ul><li><a href="/#servicios">Asesoría jurídica</a></li><li><a href="/#servicios">Asesoría sindical</a></li><li><a href="/#capacitacion">Capacitación</a></li><li><a href="/#afiliate">Afíliate</a></li></ul></div>
      <div><h4>Contacto</h4><ul><li><a href="tel:+528110984818">81 1098 4818</a></li><li><a href="mailto:serafin.garza@fasim.com.mx">Escríbenos</a></li><li><a href="https://www.facebook.com/FASIM.MX" target="_blank" rel="noopener">Facebook</a></li><li><a href="https://www.instagram.com/fasim.mx/" target="_blank" rel="noopener">Instagram</a></li><li><a href="https://www.tiktok.com/@fasim.mx" target="_blank" rel="noopener">TikTok</a></li></ul></div>
    </div>
    <div class="foot-bottom"><span>© <span id="anio">2026</span> FASIM. Todos los derechos reservados.</span><a href="/#" style="text-decoration:none">Aviso de privacidad</a></div>
  </div>
</footer><script>(function(){var t=document.getElementById('toggle'),m=document.getElementById('menu');if(t)t.addEventListener('click',function(){var o=m.classList.toggle('open');t.setAttribute('aria-expanded',o)});var a=document.getElementById('anio');if(a)a.textContent=new Date().getFullYear();})();</script><?php fasim_panel_shell_close(); fasim_panel_sidebar_script(); ?>
</body></html>