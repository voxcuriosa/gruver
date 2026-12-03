# InSchool → Outlook/Teams Kalender Sync (Oppskrift for kollegaer)

Med denne løsningen får du timeplanen din fra Visma InSchool inn som et eget kalenderlag (**InSchool**) i Outlook og Teams – uten duplikater, og med automatisk daglig oppdatering når du åpner InSchool.

---

## Del 1: Opprett «InSchool»-kalenderen i Outlook
1. Åpne [outlook.office.com](https://outlook.office.com) og gå til **Kalender**.
2. Klikk **Legg til kalender** → **Opprett tom kalender**.
3. Kall den **`InSchool`** og lagre.

---

## Del 2: Importer Power Automate-flyten (1 minutt)
*(Du slipper å bygge flyten selv – du bare importerer den ferdige filen.)*

1. Gå til [make.powerautomate.com](https://make.powerautomate.com) og logg inn med skolekontoen din.
2. Klikk **Mine flyter** → **Importer** → **Importer pakke (eldre)** (*Import Package*) og last opp `.zip`-filen du fikk delt.
3. Under **Relaterte ressurser**, klikk på **Velg under import** på Office 365 Outlook og velg din egen brukerkonto. Klikk **Importer**.
4. Åpne flyten (**Rediger**) og gjør disse to tingene:
   * Velg **`InSchool`** fra nedtrekkslisten under **Calendar Id** i de tre Outlook-boksene (*Get calendar view*, *Delete event*, *Create event*).
   * Klikk **Lagre** øverst til høyre, åpne **`manual`**-boksen og kopier **HTTP-nettadressen** (sørg for at *Hvem kan utløse flyten?* står på **Alle**).

---

## Del 3: Installer Chrome-utvidelsen (1 minutt)
1. Pakk ut `kalendersync`-mappen du fikk delt.
2. Åpne **`chrome://extensions`** i Chrome (eller Edge).
3. Slå på **Developer mode** (Utviklermodus) øverst til høyre.
4. Klikk **Load unpacked** (Last inn upakket) og velg `kalendersync`-mappen.

---

## Del 4: Første gangs oppsett
1. Finn din **Lærer-ID** i InSchool:
   * Åpne timeplanen i InSchool → trykk `F12` (eller `Cmd + Option + I` på Mac) → **Network** → **Fetch/XHR** → bla til neste uke → klikk på `current?forWeek=...` og se tallet etter `/faculty/` i URL-en (f.eks. `423516`).
2. Klikk på **InSchool Kalender Sync**-ikonet øverst i Chrome.
3. Fyll inn din **Lærer-ID** og lim inn **Power Automate Webhook URL**-en din.
4. Trykk **«Send til Power Automate»**.

Ferdig! Nå synkroniseres timeplanen din automatisk én gang i døgnet når du åpner InSchool.
