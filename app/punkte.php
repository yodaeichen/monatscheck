<?php
// Prüfpunkte wie auf dem Papierformular. Schlüssel nicht ändern (stehen in den gespeicherten Daten).
// art: 'ok' = i.O. / S.   'jn' = J (weitergemeldet) / N (nicht weitergemeldet)
$links = ['standlicht'=>'Standlicht','abblendlicht'=>'Abblendlicht','fernlicht'=>'Fernlicht','nebelscheinwerfer'=>'Nebelscheinwerfer',
 'nebelschlussleuchten'=>'Nebelschlussleuchten','heckleuchten'=>'Heckleuchten','kennzeichenleuchten'=>'Kennzeichenleuchten',
 'bremsleuchten'=>'Bremsleuchten','rueckfahrscheinwerfer'=>'Rückfahrscheinwerfer','fahrtrichtungsanzeiger'=>'Fahrtrichtungsanzeiger',
 'warnblinkanlage'=>'Warnblinkanlage','rundumkennleuchten'=>'Rundumkennleuchten','frontblitzer'=>'Frontblitzer','heckblitzer'=>'Heckblitzer',
 'heckwarnanlage'=>'Heckwarnanlage','geraeteraumbeleuchtung'=>'Geräteraumbeleuchtung','hupe'=>'Hupe','sondersignalanlage'=>'Sondersignalanlage',
 'lichtmast'=>'Lichtmast','scheibenwaschanlage'=>'Scheibenwaschanlage','scheibenwischer'=>'Scheibenwischer','reifendruck'=>'Reifendruck',
 'loeschmittelbehaelter'=>'Löschmittelbehälter','schaummittelbehaelter'=>'Schaummittelbehälter'];
$rechts = ['kraftstoffkanister'=>'Kraftstoffkanister','lenkung'=>'Lenkung','kupplung'=>'Kupplung','schaltung'=>'Schaltung',
 'betriebsbremse'=>'Betriebsbremse','feststellbremse'=>'Feststellbremse','oel_motor'=>'Ölstand Motor','oel_aggregate'=>'Ölstand Aggregate',
 'kraftstoff_fahrzeug'=>'Kraftstoffvorrat Fahrzeug','kraftstoff_aggregate'=>'Kraftstoffvorrat Aggregate','stromerzeuger'=>'Probelauf Stromerzeuger',
 'trockensaugprobe'=>'Trockensaugprobe FP','motorgeraete'=>'Probelauf motorbetriebene Geräte','verbandkasten'=>'KFZ-Verbandkasten',
 'absicherungslampen'=>'Absicherungslampen','handscheinwerfer'=>'Handscheinwerfer','geraetehalterung'=>'Gerätehalterung',
 'geraeteauszuege'=>'Geräteauszüge','geraeteraumabschluesse'=>'Geräteraumabschlüsse','dachbeladung'=>'Dachbeladung'];
$jn = ['schaeden_fahrzeug'=>'Schäden am Fahrzeug','schaeden_geraete'=>'Schäden an Gerätschaften',
 'fehlende_ausruestung'=>'Fehlende Ausrüstung / Beladung','stoerung_gemeldet'=>'Störungen an Gerätewart gemeldet'];
return ['links'=>$links, 'rechts'=>$rechts, 'jn'=>$jn];
