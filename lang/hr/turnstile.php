<?php

// Postavke → Forme (PLAN.md D-306): što drži robote podalje od svih formi, i Cloudflare Turnstile.
return [
    'turnstile.title' => 'Zaštita od spama',
    'turnstile.always' => 'Uvijek uključeno za svaku formu, a posjetitelji to ne vide:',
    'turnstile.always.trap' => 'Skriveno polje koje ispunjava samo robot.',
    'turnstile.always.time' => 'Forma poslana manje od tri sekunde nakon otvaranja ne prihvaća se.',
    'turnstile.always.limit' => 'Najviše pet poruka od jednog pošiljatelja u deset minuta.',
    'turnstile.cloudflare' => 'Cloudflare Turnstile',
    'turnstile.intro' => 'Dodatna provjera od Cloudflarea, besplatna, bez biranja slika: većina posjetitelja vidi samo mali okvir koji se sam označi. Šalje adresu i podatke o pregledniku posjetitelja Cloudflareu, pa ga navedite u pravilima privatnosti. U Cloudflareu napravite widget za domenu stranice, pa ovamo kopirajte njegova dva ključa.',
    'turnstile.get_keys' => 'Kako dobiti ključeve, kod Cloudflarea',
    'turnstile.on' => 'Provjeravaj svaku formu Turnstileom',
    'turnstile.on_hint' => 'Poruka se prihvaća samo kad Cloudflare kaže da ju je poslala osoba. Ako Cloudflare nije dostupan, poruke i dalje stižu, uz gornje provjere.',
    'turnstile.site_key' => 'Ključ stranice (site key)',
    'turnstile.site_key_hint' => 'Javni ključ: upisuje se u svaku stranicu s formom.',
    'turnstile.secret' => 'Tajni ključ (secret key)',
    'turnstile.save' => 'Spremi',
    'turnstile.saved_on' => 'Turnstile je uključen: svaka se forma provjerava kod Cloudflarea.',
    'turnstile.saved_off' => 'Spremljeno. Turnstile je isključen; provjere koje su uvijek uključene i dalje štite svaku formu.',
    'turnstile.not_saved' => 'Postavke Turnstilea nisu spremljene. Pogledajte ispod.',
    'turnstile.needs_keys' => 'Za uključivanje Turnstilea potrebna su oba ključa.',
    'turnstile.site_key_invalid' => 'To nije Turnstile ključ stranice: ponovno ga kopirajte iz Cloudflarea.',
    'turnstile.secret_invalid' => 'To nije Turnstile tajni ključ: ponovno ga kopirajte iz Cloudflarea.',
];
