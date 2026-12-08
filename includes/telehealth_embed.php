<?php
declare(strict_types=1);
// Invoke only after checking the authenticated doctor and record ownership.
function telehealth_embed_start(string $title): void {
    header('X-Frame-Options: SAMEORIGIN', true);
    header("Content-Security-Policy: frame-ancestors 'self'");
    header('Cache-Control: no-store, private');
    $root = rtrim(APP_URL, '/');
    $flash = take_flash();
    ?>
    <!doctype html><html lang="vi"><head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?=e($title)?></title>
    <script>try{document.documentElement.dataset.theme=localStorage.getItem('clinic-theme')==='dark'?'dark':'light'}catch(e){}window.addEventListener('storage',e=>{if(e.key==='clinic-theme')document.documentElement.dataset.theme=e.newValue==='dark'?'dark':'light'});</script>
    <link rel="stylesheet" href="<?=e($root)?>/assets/css/main.css?v=20261130-bg1">
    <style>body{margin:0;padding:12px;min-width:0;box-sizing:border-box;background:var(--bg);color:var(--ink)}.exam-form{min-width:0}.exam-form .table-wrap{overflow-x:auto}.exam-form #medicineTable{min-width:660px}.exam-form .two-cols{grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr))}.embedded-rx iframe{width:100%;height:70vh;border:1px solid var(--line);border-radius:8px}.embedded-rx summary{cursor:pointer;padding:10px}.exam-identity{background:var(--surface)!important;color:var(--ink);border-color:var(--line)!important}@media print{body{padding:0}}</style>
    </head><body>
    <?php if($flash):?><div class="alert <?=e($flash['type'])?>" role="status"><?=e($flash['message'])?></div><?php endif;
}
function telehealth_embed_end(): void { echo '</body></html>'; }
