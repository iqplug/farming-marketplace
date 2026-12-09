<?php
use IqpBox\Services\RfqService;
use IqpBox\Validators\ContactValidator;
// Fixes from the full engine scan (December 2026).
return [
    'an RFQ without a unit defaults to MT instead of crashing' => function () {
        $f = t_db_reset_fixture(); \IqpBox\Security\RateLimiter::clear('legacy', 'rfq_create_' . $f['buyer']);
        $id = RfqService::create($f['buyer'], ['title' => 'Full scan RFQ, no unit given', 'qty' => 2, 'description' => 'Testing the default unit is used.']);
        t_equal(\DB::fetch('SELECT unit FROM rfqs WHERE id=?', [$id])['unit'], 'MT', 'default unit');
        \DB::run('DELETE FROM rfqs WHERE id=?', [$id]);
    },
    'the contact form checks the email and the lengths' => function () {
        t_assert(ContactValidator::enquiry(['name' => 'Ada', 'email' => 'not-an-email', 'message' => 'Hello']) !== null, 'bad email refused');
        t_assert(ContactValidator::enquiry(['name' => str_repeat('A', 500), 'email' => 'a@b.co', 'message' => 'Hello']) !== null, 'long name refused');
        t_assert(ContactValidator::enquiry(['name' => 'Ada', 'email' => 'a@b.co', 'message' => str_repeat('x', 6000)]) !== null, 'long message refused');
        t_equal(ContactValidator::enquiry(['name' => 'Ada', 'email' => 'ada@example.com', 'message' => 'Hello there']), null, 'normal message accepted');
    },
];
