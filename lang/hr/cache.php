<?php

// The page cache (PLAN.md D-053).
return [
    'cache.title' => 'Privremena memorija stranica (cache)',
    'cache.intro' => 'Stranice se čuvaju onakve kakve su poslane, pa ih sljedeći posjetitelj dobiva bez upita u bazu podataka: brže je i manje opterećuje poslužitelj. Svaka promjena koju napravite u administraciji briše spremljene stranice, pa posjetitelji nikad ne vide staru stranicu.',
    'cache.on' => 'Čuvaj stranice za posjetitelje',
    'cache.kept' => 'Trenutačno spremljenih stranica: :count.',
    'cache.off_now' => 'Svaka se stranica za svakog posjetitelja izrađuje iznova.',
    'cache.save' => 'Spremi',
    'cache.clear' => 'Obriši sada',
    'cache.cleared' => 'Spremljene stranice su obrisane.',
    'cache.turned_on' => 'Privremena memorija stranica je uključena.',
    'cache.turned_off' => 'Privremena memorija stranica je isključena.',
    // D-306: koje su stranice spremljene, svaka se može ukloniti zasebno.
    'cache.list' => 'Trenutačno spremljene stranice',
    'cache.col.page' => 'Stranica',
    'cache.col.kept' => 'Spremljena',
    'cache.col.actions' => 'Radnje',
    'cache.forget' => 'Ukloni',
    'cache.address_unknown' => 'Stranica spremljena prije nego što se bilježila adresa',
    'cache.forgotten' => 'Spremljena kopija stranice :address je uklonjena. Sljedeći posjetitelj dobit će stranicu iznova izrađenu.',
    'cache.forgotten_one' => 'Spremljena stranica je uklonjena. Sljedeći posjetitelj dobit će je iznova izrađenu.',
];
