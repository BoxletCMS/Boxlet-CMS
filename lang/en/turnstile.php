<?php

// Settings → Forms (PLAN.md D-306): what keeps robots out of every form, and Cloudflare Turnstile.
return [
    'turnstile.title' => 'Protection from spam',
    'turnstile.always' => 'Always on for every form, and unseen by visitors:',
    'turnstile.always.trap' => 'A hidden field that only a robot fills in.',
    'turnstile.always.time' => 'A form sent less than three seconds after it was opened is not accepted.',
    'turnstile.always.limit' => 'At most five messages from one sender in ten minutes.',
    'turnstile.cloudflare' => 'Cloudflare Turnstile',
    'turnstile.intro' => 'An extra check from Cloudflare, free, without pictures to pick: most visitors see only a small box that ticks itself. It sends the visitor\'s address and browser details to Cloudflare, so name it in your privacy policy. Make a widget for your site\'s domain in Cloudflare, then copy its two keys here.',
    'turnstile.get_keys' => 'How to get the keys, at Cloudflare',
    'turnstile.on' => 'Check every form with Turnstile',
    'turnstile.on_hint' => 'A message is accepted only when Cloudflare says a person sent it. If Cloudflare cannot be reached, messages still come in, with the checks above.',
    'turnstile.site_key' => 'Site key',
    'turnstile.site_key_hint' => 'The public one: it is written into every page with a form.',
    'turnstile.secret' => 'Secret key',
    'turnstile.save' => 'Save',
    'turnstile.saved_on' => 'Turnstile is on: every form is checked with Cloudflare.',
    'turnstile.saved_off' => 'Saved. Turnstile is off; the checks that are always on still protect every form.',
    'turnstile.not_saved' => 'The Turnstile settings were not saved. See below.',
    'turnstile.needs_keys' => 'Turnstile needs both keys before it can be switched on.',
    'turnstile.site_key_invalid' => 'That is not a Turnstile site key: copy it again from Cloudflare.',
    'turnstile.secret_invalid' => 'That is not a Turnstile secret key: copy it again from Cloudflare.',
];
