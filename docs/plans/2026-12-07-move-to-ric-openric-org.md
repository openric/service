# Moving the reference service to ric.openric.org

Draft, 7 December 2026, for Dr Johan Pieterse. Nothing here has been done. It follows decision 3 of the [Heratio split plan](2026-12-05-heratio-split.md) (the address moves to openric.org, ric.theahg.co.za redirecting) and item 1 of the [after-the-freeze list](2026-11-29-after-the-freeze.md) (identifiers under w3id.org).

## Where things stand

| | Now |
|---|---|
| Service address | `ric.theahg.co.za`, a CNAME to `theahg.ddns.net` (169.1.122.50), this host |
| nginx | `/etc/nginx/sites-enabled/ric.theahg.co.za.conf`, root `/usr/share/nginx/OpenRiC/public`, the shared `theahg.co.za` certificate |
| Identifiers | built from `APP_URL=https://ric.theahg.co.za` (split plan: no stored row holds the host) |
| openric.org DNS | Xneelo (`ns1.host-h.net`, `ns1.dns-h.com`) |
| Other openric.org names | `viewer` and `capture` are CNAMEs to GitHub Pages; `workspace` is a CNAME to `theahg.ddns.net` with its own Let's Encrypt certificate |
| `ric.openric.org` | does not resolve yet |

: The service's address today

`workspace.openric.org` already shows the pattern: an openric.org name pointing at this host, with its own certificate. `ric.openric.org` can follow it exactly.

## Two decisions

### 1. Move the name now, or with the separate server

The split plan moves the name at the cut-over to the separate server. The name and the server are independent, though. If the name moves first, on this host, the later cut-over is only a change to where `ric.openric.org` points, and nobody outside sees it.

**Recommended: move the name now, on this host.** It finishes the separation by name without waiting for the server, and it means identifiers change once, not at a later date as well.

### 2. What the identifiers become

Every IRI the service sends today starts `https://ric.theahg.co.za/`. Moving the name changes that, unless identifiers are kept apart from the address.

| Option | Identifiers become | For | Against |
|---|---|---|---|
| A | `https://ric.openric.org/...` | One setting, can be done today | They change again if we later adopt w3id.org, which we already chose |
| B | `https://w3id.org/openric/...`, redirecting to ric.openric.org | They never need to change again, whatever the host | Needs a pull request to the public `perma-id/w3id.org` repository, usually merged within days, and the service must build IRIs from a base kept separate from `APP_URL` |
| C | stay `https://ric.theahg.co.za/...` | Nothing changes for anyone who stored them | An AHG name stays in OpenRiC's identifiers for good, which defeats the point of the move |

: Options for the service's identifiers

What the code allows, checked on 7 December: the API's entity IRIs are built from the request's own address (`url('/actor/...')` and the like, 15 places in `LinkedDataApiController.php`), so today they follow `APP_URL` and nothing else. A `RIC_BASE_URI` setting exists, but only the relationship and graph services read it. Option A therefore needs no code. Option B needs one small change first: a single helper for the identifier base, read from `RIC_BASE_URI` with `APP_URL` as its fallback, used in those 15 places and in the graph rebuild, with a test. That is a conformance-safe change, behaviour unchanged until the setting is given. A few defaults and examples also name the old host and change with the move: `IssueKey.php`, `VerifySplit.php`, `RelationshipService.php`, `RicController.php` (fallbacks only), `routes/web.php` and `OpenApiSpec.php` (examples), and the CORS list in `packages/ahg-api/config/ahg-api.php`, which must gain `https://ric.openric.org`.

**Recommended: B.** Change the identifiers once, to the form already chosen. If the w3id.org pull request is slow, move the name first and switch identifiers when it merges. Old IRIs keep working in every case, through the redirects.

Whichever is chosen, every old `ric.theahg.co.za` address must keep answering with a permanent redirect for as long as the domain is held. Archives, courses and the RiC users list have links to it.

## The steps

Who does each step is in brackets. "Root" means a shell with sudo on this host.

1. **DNS** [you, at Xneelo]: a CNAME record `ric.openric.org` to `theahg.ddns.net`, as for `workspace`.
2. **Certificate** [root]: `certbot certonly --nginx -d ric.openric.org`, once DNS answers.
   - Until stage 2: `deploy/ric.openric.org.conf` (16 Dec 2026) gives the name its own certificate and a 302 to `ric.theahg.co.za`, because nginx otherwise answered it with the default site's certificate.
3. **nginx** [root, from a script I write and you run, as with the uploads script]:
   - a `ric.openric.org` site, a copy of today's with the new name and certificate;
   - `ric.theahg.co.za` keeps its certificate and answers every request with `301` to `https://ric.openric.org$request_uri`, path and query kept;
   - `nginx -t`, then reload; the script restores the old files if the test fails.
4. **The service** [me]:
   - `APP_URL=https://ric.openric.org` (and, for option B, the identifier base), then `config:cache`;
   - `php artisan openric:rebuild-graph`, so the SPARQL store holds the new IRIs;
   - the probe and a comparison of every list total against today's figures.
5. **The specification site** [me, one commit on a branch for you to merge]: the 145 files that name `ric.theahg.co.za`, including the conformance workflow's `BASE`, so the daily probe tests the new address.
6. **Viewer and Capture** [me]: their default server and examples (4 and 3 files). The viewer's npm package needs a release for its default to change, which waits on the npm token fix.
7. **The service's own docs** [me]: README, the landing page and the API package texts.
8. **Outside** [handover]:
   - Heratio's links to the service, to the Heratio session;
   - the Learn courses that link to the navigator, to the Learn session;
   - KM, by the usual publish step.
   The redirects keep all of these working in the meantime.

## Checks after the move

- `https://ric.openric.org/api/ric/v1/` answers, and its service description gives the new address.
- An old address, such as `https://ric.theahg.co.za/reference/ric-cm/1.0.1`, answers `301` to the same path on the new name.
- An old IRI requested as JSON-LD reaches the record.
- The probe passes as it does today (76 pass, the same 3 known failures).
- SPARQL returns the new IRIs.

## Rolling back

Put the two nginx files back and `APP_URL` with them, reload, and rebuild the graph. DNS can stay as it is. Nothing in the database changes, so nothing needs restoring.

## The freeze

This changes no feature: it is the address decided on 5 December. As with the split, it runs only on your word.

## Size

About half a day of my work once DNS answers: an hour for nginx and the service, the rest for the 150-odd files that name the old address. With option B, add the w3id.org pull request and the wait for its merge.
