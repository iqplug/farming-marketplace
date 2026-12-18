<?php
use IqpBox\Services\WorldService;
/* v14.9: the hat number also carries the body choice (0-3 as before, 4-7 man, 8-11 woman). */
return [
    'man and woman avatars save and come back' => function () {
        $f = t_db_reset_fixture(); $uid = (int)$f['buyer'];
        $w = new WorldService();
        t_equal($w->saveAvatar($uid, 2, 3, 9)['hat'], 9, 'woman with a cap saved');
        t_equal($w->avatar($uid)['hat'], 9, 'woman with a cap read back');
        t_equal($w->saveAvatar($uid, 2, 3, 4)['hat'], 4, 'man, no hat saved');
    },
    'out of range body choice is refused' => function () {
        $f = t_db_reset_fixture(); $uid = (int)$f['buyer'];
        $w = new WorldService(); $bad = false;
        try { $w->saveAvatar($uid, 0, 0, 12); } catch (\InvalidArgumentException $e) { $bad = true; }
        t_assert($bad, 'hat 12 refused');
    },
];
