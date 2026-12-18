<?php
// v15.3 seller farm journey: only posts from the five platforms, embeds built from known ids, sellers only, public view.
require_once __DIR__ . '/V13HelpersTest.php';
use IqpBox\Services\FarmJourneyService as FJ;

return [
    'post links from each platform become a safe embed' => function () {
        t_equal(FJ::parse('https://youtu.be/dQw4w9WgXcQ'), ['youtube', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ'], 'youtu.be');
        t_equal(FJ::parse('youtube.com/shorts/abcDEF12345')[2], 'https://www.youtube-nocookie.com/embed/abcDEF12345', 'shorts');
        t_equal(FJ::parse('https://www.instagram.com/reel/C1abcDEF/?igsh=xyz')[2], 'https://www.instagram.com/reel/C1abcDEF/embed', 'instagram reel, tracking stripped');
        t_equal(FJ::parse('https://www.tiktok.com/@farm/video/7301234567890123456')[2], 'https://www.tiktok.com/embed/v2/7301234567890123456', 'tiktok');
        t_equal(FJ::parse('https://x.com/farm/status/1789012345678901234')[2], 'https://platform.twitter.com/embed/Tweet.html?id=1789012345678901234&dnt=true', 'x');
        t_assert(str_starts_with(FJ::parse('https://www.facebook.com/farm/posts/pfbid0abc')[2], 'https://www.facebook.com/plugins/post.php?href='), 'facebook post');
        t_assert(str_contains(FJ::parse('https://www.facebook.com/farm/videos/123456')[2], 'plugins/video.php'), 'facebook video');
    },
    'other sites and profile pages are refused as posts' => function () {
        v13_throws(fn() => FJ::parse('https://evil.example/instagram.com/p/x'), 'Facebook, Instagram');
        v13_throws(fn() => FJ::parse('https://instagram.com.evil.example/p/abcdef'), 'Facebook, Instagram');
        v13_throws(fn() => FJ::parse('javascript:alert(1)'), 'link');
        v13_throws(fn() => FJ::parse('https://www.instagram.com/myfarm/'), 'one Instagram post');
        v13_throws(fn() => FJ::parse('https://youtube.com/watch?v=<script>'), 'video');
    },
    'a seller adds, lists and removes posts; buyers cannot add' => function () {
        $f = t_db_reset_fixture(); $A = (int)$f['sellerA'];
        \DB::run('DELETE FROM farm_journey_posts WHERE seller_id=?', [$A]); \DB::run('DELETE FROM farm_social_links WHERE seller_id=?', [$A]);
        $v = FJ::add($A, 'https://youtu.be/dQw4w9WgXcQ', 'Harvest <b>day</b>');
        t_equal(count($v['posts']), 1, 'added');
        t_equal($v['posts'][0]['caption'], 'Harvest day', 'caption cleaned');
        v13_throws(fn() => FJ::add($A, 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'), 'already');
        v13_throws(fn() => FJ::add((int)$f['buyer'], 'https://youtu.be/dQw4w9WgXcQ'), 'sellers');
        $v = FJ::setLinks($A, ['instagram' => '@myfarm', 'facebook' => 'https://www.facebook.com/myfarm', 'x' => '']);
        t_equal($v['links']['instagram'], 'https://www.instagram.com/myfarm', 'handle becomes a link');
        v13_throws(fn() => FJ::setLinks($A, ['tiktok' => 'https://www.youtube.com/@x']), 'TikTok');
        t_equal(FJ::view((int)$f['buyer']), null, 'buyers have no farm journey page');
        t_assert(in_array($A, array_column(FJ::listing(), 'seller_id'), true), 'listed for buyers');
        FJ::remove((int)$f['sellerB'], $v['posts'][0]['id']);
        t_equal(count(FJ::view($A)['posts']), 1, 'another seller cannot remove it');
        t_equal(count(FJ::remove($A, $v['posts'][0]['id'])['posts']), 0, 'removed');
    },
];
