<?php
return [
    'fixture creates five accounts' => function () { $f = t_db_reset_fixture(); t_equal(count(array_filter($f, 'is_int')), 5, 'accounts'); },
];
