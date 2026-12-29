<?php
$p=urldecode(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH));
$site=htmlspecialchars(rtrim(getenv('SITE_URL')?:'http://localhost:8080','/'));
if($p==='/'||$p==='/index.html'){header('Content-Type: text/html; charset=utf-8');echo str_replace('__SITE__',$site,file_get_contents(__DIR__.'/index.html'));return true;}
if($p==='/robots.txt'){header('Content-Type: text/plain');echo "User-agent: *\nAllow: /\nDisallow: /api.php?a=callback\nSitemap: $site/sitemap.xml\n";return true;}
if($p==='/sitemap.xml'){header('Content-Type: application/xml');echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>'.$site.'/</loc></url></urlset>';return true;}
if($p==='/api.php'||preg_match('#^/img/(uploads/)?[\w-]+\.(png|jpg|webp)$#',$p)) return false;
http_response_code(404);echo 'Not found';return true;
