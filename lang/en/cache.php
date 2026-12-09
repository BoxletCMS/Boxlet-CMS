<?php

// The page cache (PLAN.md D-053).
return [
    'cache.title' => 'Page cache',
    'cache.intro' => 'Pages are kept as they were sent, and the next visitor gets them without the database: faster, and lighter on the server. Any change you make in the admin empties it, so visitors never see an old page.',
    'cache.on' => 'Keep pages for visitors',
    'cache.kept' => 'Pages kept now: :count.',
    'cache.off_now' => 'Every page is made afresh for each visitor.',
    'cache.save' => 'Save',
    'cache.clear' => 'Clear now',
    'cache.cleared' => 'The kept pages are cleared.',
    'cache.turned_on' => 'The page cache is on.',
    'cache.turned_off' => 'The page cache is off.',
    // D-306: which pages are kept, each let go on its own.
    'cache.list' => 'The pages kept now',
    'cache.col.page' => 'Page',
    'cache.col.kept' => 'Kept',
    'cache.col.actions' => 'Actions',
    'cache.forget' => 'Remove',
    'cache.address_unknown' => 'A page kept before its address was noted',
    'cache.forgotten' => 'The kept copy of :address is removed. The next visitor gets the page made afresh.',
    'cache.forgotten_one' => 'The kept page is removed. The next visitor gets it made afresh.',
];
