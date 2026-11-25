<?php

$submenu = [
];

$menu = [
    [
        'text' => 'Horários das Disciplinas',
        'url' => config('app.url') . '/courseschedules',
    ],
];

$right_menu = [];

$sistemas = array_values(array_filter(array_map(function ($value) {
    if (empty($value)) {
        return null;
    }

    $decoded = json_decode($value, true);

    return is_array($decoded) && isset($decoded['text'], $decoded['url']) ? $decoded : null;
}, [env('USP_THEME_SISTEMAS_1'), env('USP_THEME_SISTEMAS_2')])));


return [
    # valor default para a tag title, dentro da section title.
    # valor pode ser substituido pela aplicação.
    'title' => config('app.name'),

    # USP_THEME_SKIN deve ser colocado no .env da aplicação 
    'skin' => env('USP_THEME_SKIN', 'uspdev'),

    # Lista de sistemas do menu; ignora variaveis vazias
    'sistemas' => $sistemas,

    # chave da sessão. Troque em caso de colisão com outra variável de sessão.
    'session_key' => 'laravel-usp-theme',

    # usado na tag base, permite usar caminhos relativos nos menus e demais elementos html
    # na versão 1 era dashboard_url
    'app_url' => config('app.url'),

    # login e logout
    'logout_method' => 'POST',
    'logout_url' => 'logout',
    'login_url' => 'login',

    # menus
    'menu' => $menu,
    'right_menu' => $right_menu,
];
