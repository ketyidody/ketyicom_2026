# Archive API (v1)

Read-only JSON API over the photo archive, intended for the iOS app.
Base URL: `{APP_URL}/api/v1`. Every request should send `Accept: application/json`.

## Authentication

Bearer tokens (Laravel Sanctum). Only admin users can obtain a token.

### Get a token
`POST /auth/token` (rate limited: 5/min)

```json
{ "email": "admin@example.com", "password": "…", "device_name": "Jozef's iPhone" }
```

`201`:
```json
{ "token": "1|AbC…", "token_type": "Bearer", "user": { "id": 1, "name": "…", "email": "…" } }
```
Wrong credentials or non-admin → `422`.

Store the token in the Keychain and send it on every request:
`Authorization: Bearer 1|AbC…`. Tokens don't expire; revoke them instead.

| Method | Path | Description |
|---|---|---|
| `GET` | `/auth/user` | Current user — use to check a stored token is still valid |
| `DELETE` | `/auth/token` | Revoke the token used for this request (log out) → `204` |

Errors: missing/invalid token → `401`, user no longer admin or token lacks the `archive:read` ability → `403`.
Authenticated endpoints are limited to 120 requests/min (`429` when exceeded).

## Lists

All return `{ "data": [...] }`.

| Function | Request | Item shape |
|---|---|---|
| getYears | `GET /archive/years` | `{ "year": 2026, "photo_count": 228 }` (newest first) |
| getMonthsForYear | `GET /archive/years/{year}/months` | `{ "year": 2026, "month": 8, "name": "August", "photo_count": 140 }` |
| — | `GET /archive/cameras` | `{ "name": "Nikon FM2", "photo_count": 192 }` |
| — | `GET /archive/films` | `{ "name": "Kodak Gold 200", "photo_count": 38 }` |
| — | `GET /archive/locations` | `{ "name": "Bratislava", "photo_count": 12 }` |

## Photos

All photo endpoints are paginated (`?page=`, `?per_page=` 1–100, default 50), ordered by path
(year → month → camera → film → filename).

| Function | Request |
|---|---|
| getAllPhotos | `GET /archive/photos` (no parameters) |
| getPhotosForYear | `GET /archive/years/{year}/photos` |
| getPhotosForMonth | `GET /archive/years/{year}/months/{month}/photos` |
| getPhotosForCamera | `GET /archive/cameras/{camera}/photos` |
| getPhotosForFilm | `GET /archive/films/{film}/photos` |
| getPhotosForLocation | `GET /archive/locations/{location}/photos` |
| getPhotosForFilter | `GET /archive/photos?year=&month=&camera=&film=&location=&search=` |

- Path names are the exact `name` values from the list endpoints, percent-encoded
  (`/archive/cameras/Hasselblad%20501CM/photos`). Slashes inside a name are fine.
- Filter parameters are all optional and combined with AND. `search` matches filename, title,
  description and location. `location=__none__` returns photos with no location set.
- Invalid filter values (e.g. `month=13`) → `422` with `{ "message": …, "errors": { … } }`.

Response:
```json
{
  "data": [
    {
      "id": 63,
      "filename": "2026-08-04-1266.jpg",
      "title": null,
      "description": null,
      "year": 2026,
      "month": 8,
      "camera": "Nikon FM2",
      "film": "Ilford HP5 plus",
      "location": null,
      "width": 2600,
      "height": 1733,
      "file_size": 2124193,
      "images": {
        "thumbnail": "https://…/api/v1/archive/photos/63/image/thumbnail?expires=…&signature=…",
        "medium": "https://…/image/medium?…",
        "original": "https://…/image/original?…",
        "expires_at": "2026-12-03T19:47:40+00:00"
      },
      "created_at": "2026-12-03T18:07:23+00:00",
      "updated_at": "2026-12-03T18:07:23+00:00"
    }
  ],
  "links": { "first": "…", "last": "…", "prev": null, "next": "…" },
  "meta": { "current_page": 1, "last_page": 3, "per_page": 50, "total": 140, "from": 1, "to": 50 }
}
```

Load more by following `links.next` until it is `null`.

### Image URLs

`images.*` are signed URLs that work **without** the Authorization header, so they can be
passed straight to `AsyncImage` or an image cache. They expire at `expires_at`, which is
aligned to a fixed window (`ARCHIVE_API_IMAGE_URL_TTL` in `.env`, 60 min by default), so a URL
is valid for 60–120 min after it was issued. After that the server returns `403` and the app
should re-fetch the photo list to get fresh URLs.

Sizes: `thumbnail` (max 480px), `medium` (max 1600px), `original` (the file as stored).
All listings within the same window return identical URLs, so a URL-keyed cache (`URLCache`,
Kingfisher, Nuke) gets hits; when the window rolls over, every URL changes. If you want the
cache to survive that, key it by `id` + size instead.
