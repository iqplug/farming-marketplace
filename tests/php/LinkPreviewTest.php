<?php
// v15.30: WhatsApp, Facebook and others show the picture on the first share only when its size is given.
return [
    'every page gives link previews a title, text and a picture with its size' => function () {
        $r = new \IqpBox\Http\PageRenderer('https://iqpbox.com'); $shell = file_get_contents(dirname(__DIR__, 2) . '/index.html');
        foreach (['/', '/shop', '/prices', '/blog'] as $u) {
            $h = $r->render($r->resolve($u, []), $shell);
            foreach (['og:title', 'og:description', 'og:url', 'og:image', 'og:image:type', 'og:image:width', 'og:image:height', 'og:image:alt'] as $k)
                t_assert(substr_count($h, 'property="' . $k . '"') === 1, "$u has one $k");
            preg_match('#og:image" content="https://iqpbox.com(/[^"]+)"#', $h, $m); $f = dirname(__DIR__, 2) . $m[1];
            t_assert(is_file($f) && filesize($f) < 300000, "$u picture exists and is under 300 KB (WhatsApp)");
        }
    },
];
