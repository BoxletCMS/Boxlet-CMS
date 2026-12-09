<?php

// llms.txt, the site described for AI tools (PLAN.md D-151).
return [
    'llms.title' => 'Za AI tražilice (llms.txt)',
    'llms.intro' => 'Boxlet izrađuje datoteku llms.txt: naziv vaše web-stranice, opis početne stranice i svaku objavljenu stranicu s njezinim opisom, kao kratak tekst koji AI asistenti i agenti čitaju kako bi razumjeli web-stranicu. Nastaje iz onoga što ste već napisali i ažurira se svaki put kad nešto objavite. Ne određuje smiju li AI tvrtke koristiti vaše stranice za učenje svojih modela; za to služi robots.txt.',
    'llms.on' => 'Opiši web-stranicu za AI alate (llms.txt)',
    'llms.view' => 'Pogledaj llms.txt',
    'llms.cannot_write' => 'Datoteku llms.txt nije moguće zapisati: web-poslužitelj ne smije pisati u mapu public. Zamolite pružatelja hostinga da mu to omogući, kao i za sitemap.xml.',
    'llms.off_now' => 'Datoteka llms.txt trenutačno ne postoji.',
    'llms.owners_own' => 'Na ovoj web-stranici već postoji vaša vlastita datoteka llms.txt, bez Boxletove oznake. Boxlet je ostavlja kakva jest.',
    'llms.save' => 'Spremi',
    'llms.charset' => 'Ako se slova poput č ili crtica — u datoteci llms.txt prikazuju kao čudni znakovi, web-poslužitelj ne javlja da je datoteka u UTF-8. Na nginxu dodajte ovaj redak u server blok web-stranice (u CloudPanelu: Vhost web-stranice) ili zamolite pružatelja hostinga da to učini:',
    'llms.turned_on' => 'Datoteka llms.txt je zapisana.',
    'llms.turned_off' => 'Datoteka llms.txt je isključena i uklonjena.',
];
