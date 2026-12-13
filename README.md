# Emma's blog: backend

A personal blog that combines seven open web standards in one working whole: **RSS**, **Webmention**, **ActivityPub**, **Linked data & SPARQL**, **OpenLayers & OSM**, **interactive projection mapping** and **tinySSB**. I write about whatever keeps me busy (tech, knitting and crochet, horses, frustrations, life), and a post can optionally be linked to a place.

This repository is the **Laravel backend**: the JSON API for the Vue frontend and the machine-facing protocol layer (feeds, webmentions, ActivityPub, RDF). The frontend lives in [`webtopics-frontend`](https://github.com/Ell-mp3/webtopics-frontend).

Made by Emma De Clercq for the course *Web Topics* (Bachelor ICT, Odisee, 2026–2027).

## Live

| | URL |
|---|---|
| Blog (frontend) | https://emma.the-hivemind.be/webtopics/ |
| Backend root | https://emma.the-hivemind.be/backend/webtopics/ |
| RSS feed | https://emma.the-hivemind.be/backend/webtopics/feed.xml |
| RDF (Turtle) | https://emma.the-hivemind.be/backend/webtopics/data/blog.ttl |
| ActivityPub actor | https://emma.the-hivemind.be/backend/webtopics/ap/actor |
| Fediverse handle | `@blog@emma.the-hivemind.be` |

## Why a separate backend

Feed readers, Mastodon and webmention receivers don't run JavaScript, so a Vue page is empty to them. The frontend is the site for people; this backend renders everything machines need as real HTML, XML, JSON-LD or Turtle. For example, `/posts/{slug}` is a small Blade page with **h-entry** microformats. It is the `source` of every webmention I send, because the receiver has to find the link in the HTML.

## Topics and where to find them

| Topic | What it does | Main code |
|---|---|---|
| **RSS** | Valid RSS 2.0 feed of all posts plus one feed per category (with cover images via `media:content`); reader page that merges external RSS/Atom feeds (blogs, YouTube playlists), sorted by date | `/feed.xml`, `/categories/{slug}/feed.xml`, `App\Services\FeedReader`, `Api\ReaderController`, `tests/Feature/RssFeedTest.php` |
| **Webmention** | Receives webmentions, verifies that the source really links to the post and parses its microformats (like, reply, repost, mention, author h-card); sends webmentions to every external link in a new post | `POST /webmention`, `VerifyWebmention` job, `SendWebmentions` job, `App\Services\WebmentionSender` |
| **ActivityPub** | Own implementation, no platform API: actor with public key, WebFinger, outbox with `Create{Note}`, Follow → Accept, delivery to followers with signed POSTs, incoming HTTP Signatures verified | `/ap/actor`, `/ap/outbox`, `/ap/inbox`, `/.well-known/webfinger`, `DeliverToFollowers`, `AcceptFollow`, `php artisan ap:keys` |
| **Linked data & SPARQL** | Posts, places, categories and author exported as Turtle (schema.org, FOAF, SKOS, WGS84), places linked to Wikidata with `owl:sameAs`, loaded into Apache Jena Fuseki; a fixed set of queries (incl. federated `SERVICE` queries to Wikidata) exposed through a read-only API with caching | `App\Services\TurtleExporter`, `App\Services\SparqlClient`, `App\Services\SparqlQueries`, `Api\SparqlController`, `php artisan sparql:load`, `tests/Feature/TurtleExportTest.php` |
| **OpenLayers & OSM** | GeoJSON of all places with their posts (filterable by category) for the map in the frontend | `places.geojson` endpoint |
| **Projection mapping** | Frontend only; the projection polls the same GeoJSON so a new post shows up within 10 s | see frontend |
| **tinySSB** | Documentation only (agreed with the lecturer): a blog post about the workshop and a comparison with ActivityPub | `content/posts/2026-12-13-tinyssb.md` |

## Tech stack

- Laravel 13, PHP 8.5, MySQL 8.4
- Apache Jena Fuseki (triplestore, only reachable from the server itself)
- Database queue + scheduler for webmentions and ActivityPub delivery
- Docker Compose for local development
- `mf2/mf2` for microformats, `sweetrdf/easyrdf` in the tests
- GD + EXIF for resizing post images (optional, the originals are used without them)

## Local setup

You need Docker. `artisan` and `composer` run **inside** the `app` container.

```bash
git clone git@github.com:Ell-mp3/webtopics-backend.git
cd webtopics-backend
cp .env.example .env                    # then fill in the passwords

docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan ap:keys
docker compose exec app php artisan migrate:fresh --seed
docker compose exec app php artisan sparql:load
```

| Service | Address |
|---|---|
| Laravel | http://localhost:8000 |
| phpMyAdmin | http://localhost:8080 |
| MySQL | localhost:3307 |
| Fuseki | http://127.0.0.1:3030 |

`migrate:fresh --seed` creates the categories, places and external feeds and imports every post from `content/posts/`. The `queue` and `scheduler` containers start with `docker compose up`.

> Local webmentions and ActivityPub deliveries go to real servers but carry `localhost` URLs that nobody can reach. Test the protocols on the live site.

### Configuration

All settings are in `.env`; `.env.example` lists every variable. The most important ones:

| Variable | Meaning |
|---|---|
| `APP_URL` | Public URL of this backend (live: `https://emma.the-hivemind.be/backend/webtopics`). Every generated URL (feeds, ActivityPub ids, RDF IRIs, webmention source) is built from it. |
| `FRONTEND_URL` | Public URL of the Vue site, used for human-facing links. |
| `AP_USERNAME`, `AP_DOMAIN` | Fediverse handle (`@blog@emma.the-hivemind.be`). |
| `DB_*` | MySQL connection. |

Secrets are never committed.

## Writing a post

Posts are Markdown files in `content/posts/`, named `YYYY-MM-DD-slug.md`:

```markdown
---
title: Landloper
category: it            # category slug
place: Oosterzele       # optional, must exist in PlaceSeeder
summary: A must try!
published_at: "2026-12-13 17:30"
image: landloper.png    # optional, file in public/media/posts/
image_alt: Title screen of the game   # required with image
---

Text in **Markdown**. External links get a webmention automatically.
```

Images go in `public/media/posts/` and are committed together with the post. Then:

```bash
docker compose exec app php artisan posts:import content/posts --dry-run   # validate only
docker compose exec app php artisan posts:import content/posts --prune     # import, delete removed posts
```

The import is all or nothing: an unknown category or place, a duplicate slug or a missing image stops it without changing anything. Front matter keys are lowercase. Places and categories are managed in `database/seeders/PlaceSeeder.php` and `CategorySeeder.php`.

## Tests

```bash
docker compose exec app php artisan test
```

Among other things, the tests check the RSS feeds (required fields, order, drafts excluded, category feeds) and the Turtle export (valid Turtle, ≥ 20 records, Wikidata links, escaping).

## Deployment

Every push to `staging` runs a GitHub Actions workflow: tests, then rsync to the Hetzner server, followed by `composer install --no-dev`, `migrate --force`, `optimize`, `ap:keys`, `queue:restart`, `db:seed --force` (seeders + post import), `sparql:load` and a php-fpm reload. A failing test or an invalid post stops the deploy.

Required repository secrets: `SERVER_IP`, `SSH_USER`, `SSH_PRIVATE_KEY`.

On the server, nginx serves the backend under `/backend/webtopics` and sends `/.well-known/webfinger` to Laravel. A queue worker and the scheduler run as services, and Fuseki listens on `127.0.0.1` only.

## License

The code is released under the [MIT License](LICENSE).
The blog posts in `content/posts/` and the images in `public/media/posts/` are my own work and are **not** covered by that license.
