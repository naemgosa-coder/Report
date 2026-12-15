<?php // ต้องตั้ง $page_title ก่อน include ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($page_title) ?> | Martha Group Sales</title>
<script>try { if (localStorage.getItem('theme') === 'dark') document.documentElement.dataset.theme = 'dark'; } catch (e) {}</script>
<link rel="stylesheet" href="css/theme.css?v=<?= filemtime(__DIR__ . '/../css/theme.css') ?>">
