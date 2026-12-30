# Palec.net B-Complex

**Verze:** 1.8.0

Agenturní WordPress plugin — klasická instalace ZIP → Aktivovat → **Nastavení → B-Complex**.

## SEO / GSC — co je a není možné

| Požadavek | Stav v B-Complex |
|-----------|------------------|
| WP obsah vs počet URL v sitemap | Ano — modul SEO inventura (alert jen při problému) |
| GSC „kolik je indexováno“ vs WP | Oficiální API **nemá** spolehlivý agregát; potřeba OAuth/service account + URL Inspection (kvóty) — zatím ne |
| GSC poor / needs improvement / canonical | Zůstává v GSC UI; budoucí volitelné napojení |
| AI crawlery allow/block | Ano — robots.txt |
| Základní Schema + FAQ per-page | Ano — vypne se při Rank Math/Yoast |
| LCP / kontrast / obrázky | Ano — PageSpeed Insights API (ne GSC OAuth) |

## Nové v 1.8.0

Náhrada dalších pluginů. Bez vyplněného nastavení se na webu nic nezmění, jen se začne zapisovat historie změn a v profilu přibude výběr obrázku.

| Modul | Nahrazuje | Přechod |
|---|---|---|
| Odesílání pošty přes SMTP | WP Mail SMTP, FluentSMTP (jen účty typu SMTP) | tlačítko „Převzít účet“ na kartě Dozor a e-mail, pak starý plugin vypnout |
| Historie změn | Simple History | začíná se od nuly |
| Vlastní adresa přihlášení | WPS Hide Login | stejnou adresu vyplnit na kartě Zabezpečení, pak starý plugin vypnout |
| Řazení příspěvků | Simple Custom Post Order, Post Types Order | pořadí zůstane, u Post Types Order je potřeba vybrat typy obsahu |
| Vlastní profilový obrázek | One User Avatar (WP User Avatar) | obrázky se převezmou samy |
| Agenturní administrace: kontakt na podporu, patička, logo, barva přihlášení | White Label CMS (základ) | vyplnit ručně |

- Dokud starý plugin běží, odpovídající modul mu nepřekáží.
- SMTP: při uložení se zkusí přihlášení k serveru, a když selže, odesílání se nezapne. Heslo je v databázi zašifrované, není v exportu a dá se místo toho nastavit konstantou `PALEC_SMTP_PASSWORD`. Po změně účtu se 2FA vypne, dokud znovu neověříte poštu kódem.
- Nouzové vypnutí vlastní adresy přihlášení: `define( 'PALEC_DISABLE_LOGIN_URL', true );` ve `wp-config.php`.
- Lightbox listuje všemi obrázky na stránce, ukazuje popisky a nekoliduje s lightboxem Elementoru. Nahrazuje Simple Lightbox.
- Import nastavení ze starší verze nechá novější volby, jak byly; dřív by je vypnul.
- Neúspěšný test e-mailu ukáže skutečnou příčinu.

## Nové v 1.7.0

- Nastavení je rozdělené do karet podle témat a dá se v něm hledat. Přepínač modulu je na stejné kartě jako jeho podrobné volby.
- Vlastní kódy jsou jednou z karet, z menu Nastavení zmizely.
- Oprava: při vypnutých komentářích zmizí jejich ikona i z horní lišty.

## Nové v 1.6.0

- Přihlášení jen z ČR a SR: `wp-login.php` vrátí ostatním zemím chybu 403. Ve výchozím stavu zapnuto, **i na webech aktualizovaných ze starší verze**. Lze přidat povolené IP adresy a rozsahy; kdo plugin aktivuje ze zahraničí, má svou adresu povolenou automaticky. Nouzové vypnutí: `define( 'PALEC_DISABLE_LOGIN_COUNTRY', true );` ve `wp-config.php`.
- Soubor `xmlrpc.php` se blokuje celý (403), dosud zůstávaly funkční pingbacky. Neplatí pro weby propojené přes Jetpack. Lze vypnout v nastavení.
- Za Cloudflare se blokace po neúspěšných přihlášeních řídí skutečnou IP adresou návštěvníka, ne společnou adresou Cloudflare.
- Nový modul Vlastní kódy (Nastavení → Vlastní kódy): PHP, HTML, CSS a JavaScript, náhrada za WPCode Lite včetně převzetí jeho kódů. Kód, který po zapnutí shodí web, se sám vypne. Nouzové vypnutí: `define( 'PALEC_DISABLE_SNIPPETS', true );` ve `wp-config.php`.
- Bezpečnostní oprava: čištění nahrávaných SVG šlo obejít podvrženým typem souboru nebo zakódovaným odkazem. Nově projdou jen povolené kreslicí prvky.
- Vypnuté komentáře: staré komentáře už nejdou číst ani přes REST API a RSS a šablona neukazuje jejich počet.
- Seznam rozsahů CZ/SK je součástí pluginu (`data/ip-ranges.php`). Před vydáním nové verze ho obnovte: `php tools/aktualizovat-ip-rozsahy.php`.

## Nové v 1.5.3

- Adresy stylů a skriptů si nechávají parametr `?ver=`, jen číslo verze WordPressu v něm nahrazuje otisk. Bez parametru prohlížeč po aktualizaci WordPressu používal staré soubory z mezipaměti: zdvojené ikony v horní liště a „Editor se zhroutil“.

## Nové v 1.5.2

- Editor souborů šablon a pluginů se vypíná přes oprávnění, ne konstantou `DISALLOW_FILE_EDIT`. Kvůli ní GP Premium přestal v Elements spouštět PHP a vypisoval ho do stránky.

## Nové v 1.5.1

- Přihlašovací jména už neprozradí adresa `/?author=1`, sitemapa uživatelů ani oEmbed.

## Nové v 1.5.0

- 2FA se začne vynucovat až po ověření pošty: administrátor si nechá poslat kód a opíše ho (Nastavení → B-Complex → Nástroje). Weby aktualizované ze starší verze mají 2FA dál zapnutou.
- Když se kód při přihlášení nepodaří odeslat, uživatel uvidí chybu místo hlášky „odeslali jsme kód“. Nouzové vypnutí: `define( 'PALEC_DISABLE_2FA', true );` ve `wp-config.php`.
- Bezpečnostní oprava: pole `palec_otp_code` v přihlašovacím požadavku umožňovalo obejít captchu, blokaci IP i 2FA.
- Oprava captchy: token se posílá ve skrytém poli formuláře, ne v cookie.
- Automatické aktualizace z GitHubu (lze vypnout) a tlačítko „Zkontrolovat aktualizaci teď“. Token je potřeba jen pro privátní repozitář.
- Týdenní report z cronu už nehlásí falešnou chybu REST API 401 ani „selhanou“ úlohu, která jen čeká ve frontě.
- Deaktivace pluginu odstraní jeho úlohy z WP-Cronu.

## Nové v 1.4.4

- Aktualizace z privátního GitHubu `zurekj/b-complex` (Plugin Update Checker). Token jen v `wp-config.php` jako `PALEC_GITHUB_TOKEN`. InfiniteWP čte stejný kanál jako WP admin.

## Aktualizace (GitHub)

Plugin **není** na wordpress.org. Novou verzi pozná z GitHub Release (tag `vX.Y.Z` + asset `palec-b-complex.zip`).

1. Repozitář je veřejný, weby nepotřebují žádný token. (Kdyby byl znovu privátní, stačí do `wp-config.php` přidat `PALEC_GITHUB_TOKEN` s právem Contents: Read.)

2. Na webech bez funkčního tokenu je první nasazení 1.5.0 ruční (ZIP / InfiniteWP overwrite). Další verze už uvidíte v Pluginech i v InfiniteWP.

3. Vydání nové verze: zvedněte `Version` v `palec-b-complex.php`, push, tag `vX.Y.Z`. GitHub Action přiloží správně zabalený ZIP. Repo může mít v kořeni soubory pluginu, nebo složku `palec-b-complex/`.

4. Nesmí to běžet jako mu-plugin — WordPress ani InfiniteWP mu-plugins neupdatují.

Lokálně vypnete kontrolu: `define( 'PALEC_DISABLE_UPDATER', true );`

## Nové v 1.4.3

- Application Passwords (REST API) jsou oddělené od Základní bezpečnosti: XML-RPC a výpis uživatelů zůstávají vypnuté, aplikační hesla lze povolit zvlášť (výchozí: vypnuto)

## Nové v 1.4.2

- Remote monitor: Site Health z cronu už nenačítá chybějící `wp_check_php_version()` (FATAL na `wp-cron.php`)

## Nové v 1.4.1

- Skrýt admin hlášky pluginů/šablon pro ne-master účty (jeden přepínač)

## Nové v 1.4.0

- AI crawlery, Schema/FAQ, SEO inventura  


## Instalace

```powershell
Compress-Archive -Path ".\palec-b-complex" -DestinationPath ".\palec-b-complex.zip" -Force
```
