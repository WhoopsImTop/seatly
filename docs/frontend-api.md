# Seatly API – Frontend-Integrationsleitfaden

Diese Dokumentation beschreibt, wie du die Seatly REST API (v1) in einer Gast-Buchungs-App oder einem Admin-Dashboard einbindest.

**Basis-URL:** `{API_BASE}/api`  
Beispiel lokal: `http://localhost:8000/api`

Alle Requests und Responses sind **JSON**. Setze `Content-Type: application/json` und `Accept: application/json`.

---

## Inhaltsverzeichnis

1. [Architektur](#architektur)
2. [Lokale Entwicklung](#lokale-entwicklung)
3. [HTTP-Konventionen](#http-konventionen)
4. [API-Client (JavaScript/TypeScript)](#api-client-javascripttypescript)
5. [Authentifizierung](#authentifizierung)
6. [Öffentliche Endpunkte (Gast)](#öffentliche-endpunkte-gast)
7. [Admin-Endpunkte](#admin-endpunkte)
8. [Domain-Modelle](#domain-modelle)
9. [UI-Flows](#ui-flows)
10. [Fehlerbehandlung](#fehlerbehandlung)
11. [CORS (Backend-Setup)](#cors-backend-setup)
12. [Checkliste Go-Live](#checkliste-go-live)
13. [TypeScript-Typen (Anhang)](#typescript-typen-anhang)

---

## Architektur

Es gibt **zwei getrennte Frontend-Kontexte**, die dieselbe API nutzen:

| App | Auth | Typische Routes |
|-----|------|-----------------|
| **Gast-Buchung** (Widget / Microsite) | Nur Header `X-Tenant-ID` | `availability`, `POST reservations`, `GET reservations/token/{token}` |
| **Admin-Dashboard** | `X-Tenant-ID` + Bearer Token (Sanctum) | Reservierungen, Tische, Settings, Dashboard |

**Multitenancy:** Jedes Restaurant ist ein **Tenant** (UUID). Der Tenant wird fast immer über den Header `X-Tenant-ID` übergeben – nicht über Subdomains.

```mermaid
sequenceDiagram
    participant FE as Frontend
    participant API as Seatly_API

    Note over FE,API: Gast-Buchung
    FE->>API: X-Tenant-ID + GET availability
    FE->>API: X-Tenant-ID + POST reservations

    Note over FE,API: Admin
    FE->>API: POST login mit email und password
    API-->>FE: Bearer Token + tenant
    FE->>API: X-Tenant-ID aus Login + Authorization Bearer
```

---

## Lokale Entwicklung

### Backend starten

```bash
php artisan migrate
php artisan db:seed
php artisan serve
```

### Demo-Zugangsdaten (nach Seed)

| Rolle | Wert |
|-------|------|
| Tenant-Slug | `demo-restaurant` |
| Admin-E-Mail | `admin@seatly.test` |
| Admin-Passwort | `password` |

Die **Tenant-UUID** wird beim Seed generiert. Ermittle sie z. B. so:

```bash
php artisan tinker
>>> \App\Models\Tenant::where('slug', 'demo-restaurant')->value('id');
```

In Produktion kommt die UUID aus eurer Mandanten-Konfiguration (nicht den Slug hardcoden).

### Frontend-Umgebungsvariablen

```env
# Vite / Next / etc.
VITE_API_BASE_URL=http://localhost:8000/api
VITE_TENANT_ID=<uuid-des-restaurants>
VITE_GUEST_PORTAL_URL=http://localhost:5173
```

- `VITE_API_BASE_URL` – endet mit `/api`
- `VITE_TENANT_ID` – nur für **Gast-Buchung** (öffentliche Routes); Admin erhält `tenant.id` automatisch beim Login
- `VITE_GUEST_PORTAL_URL` – Basis-URL der **Gast-Frontend-App**; muss mit Backend `GUEST_PORTAL_URL` übereinstimmen (E-Mail-Links zeigen auf `{GUEST_PORTAL_URL}/reservations/{token}`)

---

## HTTP-Konventionen

### Erfolgsantwort

```json
{
  "success": true,
  "data": { }
}
```

Erstellt (201): gleiches Format mit `"success": true`.

### Fehlerantworten

| HTTP | Bedeutung | Beispiel-Body |
|------|-----------|---------------|
| 400 | `X-Tenant-ID` fehlt | `{ "success": false, "message": "Missing X-Tenant-ID header" }` |
| 403 | Admin-Token passt nicht zum Tenant-Header | `{ "success": false, "message": "Forbidden" }` |
| 404 | Tenant/Ressource nicht gefunden | `{ "success": false, "message": "Not found" }` |
| 422 | Validierung oder Slot nicht frei | siehe unten |
| 429 | Rate-Limit (nur Public-Routes) | Laravel-Standard-429-Body |

**Validierung (422):**

```json
{
  "success": false,
  "message": "Validation failed",
  "errors": {
    "email": ["The email field is required."]
  }
}
```

**Slot nicht verfügbar (422, ohne `errors`):**

```json
{
  "success": false,
  "message": "The selected time slot is not available"
}
```

### Header-Matrix

| Route-Gruppe | `X-Tenant-ID` | `Authorization` |
|--------------|---------------|-----------------|
| `POST /v1/auth/login` | Nein | Nein (liefert `tenant` in der Response) |
| Public: `availability`, `POST reservations`, `token/{token}` | **Ja** | Nein |
| Admin (alle anderen `/v1/*` mit Auth) | **Ja** | `Bearer {token}` |

### Rate Limiting (Public)

Öffentliche Endpunkte sind auf **10 Requests pro Minute pro IP** begrenzt. Availability nicht bei jedem Tastendruck neu laden – debouncen (z. B. 300–500 ms nach Datumsänderung).

---

## API-Client (JavaScript/TypeScript)

Empfohlen: ein zentraler Wrapper. **Kein Cookie-Auth** – nur Bearer Token für Admin.

```typescript
const API_BASE = import.meta.env.VITE_API_BASE_URL; // z.B. http://localhost:8000/api

let tenantId = import.meta.env.VITE_TENANT_ID ?? '';
let authToken: string | null = null;

export function setTenantId(id: string) {
  tenantId = id;
}

export function setAuthToken(token: string | null) {
  authToken = token;
}

type ApiResult<T> =
  | { ok: true; data: T; status: number }
  | { ok: false; message: string; errors?: Record<string, string[]>; status: number };

export async function apiRequest<T>(
  path: string,
  options: RequestInit & { skipTenant?: boolean; skipAuth?: boolean } = {},
): Promise<ApiResult<T>> {
  const { skipTenant, skipAuth, ...fetchOptions } = options;
  const headers = new Headers(fetchOptions.headers);

  headers.set('Accept', 'application/json');
  if (fetchOptions.body && !(fetchOptions.body instanceof FormData)) {
    headers.set('Content-Type', 'application/json');
  }
  if (!skipTenant && tenantId) {
    headers.set('X-Tenant-ID', tenantId);
  }
  if (!skipAuth && authToken) {
    headers.set('Authorization', `Bearer ${authToken}`);
  }

  const response = await fetch(`${API_BASE}${path}`, {
    ...fetchOptions,
    headers,
  });

  const json = await response.json().catch(() => ({}));

  if (!response.ok || json.success === false) {
    return {
      ok: false,
      message: json.message ?? 'Request failed',
      errors: json.errors,
      status: response.status,
    };
  }

  return { ok: true, data: json.data as T, status: response.status };
}
```

**Token speichern:** `localStorage` oder `sessionStorage`. Bei **403** Token löschen und zum Login umleiten. XSS-Risiko beachten – Token nicht in URLs loggen.

**Login-Beispiel:**

```typescript
const result = await apiRequest<LoginResponse>(
  '/v1/auth/login',
  {
    method: 'POST',
    skipTenant: true,
    skipAuth: true,
    body: JSON.stringify({
      email: 'admin@seatly.test',
      password: 'password',
    }),
  },
);

if (result.ok) {
  setAuthToken(result.data.token);
  setTenantId(result.data.tenant.id); // für X-Tenant-ID bei Admin-Requests
  localStorage.setItem('seatly_token', result.data.token);
  localStorage.setItem('seatly_tenant', JSON.stringify(result.data.tenant));
}
```

---

## Authentifizierung

### Login (Admin)

```http
POST /api/v1/auth/login
Content-Type: application/json

{
  "email": "admin@seatly.test",
  "password": "password"
}
```

Der Tenant wird **automatisch** aus dem User-Datensatz ermittelt – kein `tenant_id` im Request nötig.

**Response 200:**

```json
{
  "success": true,
  "data": {
    "token": "1|abcdef...",
    "user": {
      "id": 1,
      "name": "Demo Admin",
      "email": "admin@seatly.test"
    },
    "tenant": {
      "id": "550e8400-e29b-41d4-a716-446655440000",
      "name": "Demo Restaurant",
      "slug": "demo-restaurant"
    }
  }
}
```

Das Frontend speichert `data.tenant.id` und sendet es bei allen Admin-Requests als `X-Tenant-ID`.

Falsche Zugangsdaten: **422** mit `errors.email`.  
Gleiche E-Mail+Passwort in mehreren Tenants (selten): **422** – Support kontaktieren.

### Logout (Admin)

```http
POST /api/v1/auth/logout
X-Tenant-ID: {tenant-uuid}
Authorization: Bearer {token}
```

**Response 200:** `{ "success": true, "data": null }`  
Löscht das aktuelle Token serverseitig – im Frontend ebenfalls `setAuthToken(null)` und Storage leeren.

---

## Öffentliche Endpunkte (Gast)

### Tenant-Branding (ohne `X-Tenant-ID`)

```http
GET /api/v1/public/tenants/{slug}
```

Liefert `id`, `name`, `slug`, `logo_url`, `primary_color`, `max_party_size` für die gebrandete Buchungsseite unter `/book/{slug}`.

---

Alle folgenden Routes benötigen `X-Tenant-ID`. Kein Bearer Token.

### Verfügbarkeit abfragen

```http
GET /api/v1/availability?date=2026-06-10&persons=2
X-Tenant-ID: {tenant-uuid}
```

| Query | Typ | Pflicht | Beschreibung |
|-------|-----|---------|--------------|
| `date` | `YYYY-MM-DD` | Ja | Ab heute (`after_or_equal:today`) |
| `persons` | integer ≥ 1 | Ja | Personenzahl |

**Response 200:**

```json
{
  "success": true,
  "data": {
    "slots": [
      { "time": "11:00", "available_tables": 3 },
      { "time": "12:30", "available_tables": 2 }
    ]
  }
}
```

**Wichtig für die UI:** Zeiten sind im Raster **`default_duration`** (Standard 90 Minuten). Typische Slots: `11:00`, `12:30`, `14:00` – nicht jede Viertelstunde. Zeige **nur** Zeiten aus `slots[].time` zur Auswahl an und sende exakt diese `time` bei der Buchung.

Geschlossene Tage → `slots: []`.

**curl:**

```bash
curl -s "http://localhost:8000/api/v1/availability?date=2026-06-10&persons=2" \
  -H "X-Tenant-ID: YOUR_TENANT_UUID" \
  -H "Accept: application/json"
```

---

### Online-Reservierung anlegen

```http
POST /api/v1/reservations
X-Tenant-ID: {tenant-uuid}
Content-Type: application/json

{
  "date": "2026-06-10",
  "time": "11:00",
  "persons": 2,
  "first_name": "Max",
  "last_name": "Mustermann",
  "email": "max@example.com",
  "phone": "+491701234567",
  "allergies": "Gluten",
  "notes": "Fensterplatz wenn möglich"
}
```

| Feld | Pflicht | Beschreibung |
|------|---------|--------------|
| `date` | Ja | Buchungsdatum |
| `time` | Ja | `H:i` (z. B. `11:00`) – muss in `availability` vorkommen |
| `persons` | Ja | 1 … `max_party_size` (aus Settings, Standard 10) |
| `first_name` | Ja | |
| `last_name` | Nein | |
| `email` | Ja | Bestätigungs-Mail |
| `phone` | Nein | |
| `allergies` | Nein | |
| `notes` | Nein | |

**Response 201:** `data` enthält die Reservierung inkl. `token` (UUID), `status: "pending"`, `guest`, berechnetes `end_time`.

```json
{
  "success": true,
  "data": {
    "id": 1,
    "token": "a1b2c3d4-e5f6-7890-abcd-ef1234567890",
    "status": "pending",
    "source": "online",
    "persons": 2,
    "start_time": "2026-06-10T11:00:00.000000Z",
    "end_time": "2026-06-10T12:30:00.000000Z",
    "guest": {
      "id": 1,
      "first_name": "Max",
      "email": "max@example.com"
    }
  }
}
```

Nach Erfolg: Redirect zur Gast-Ansicht  
`/book/{slug}/reservations/{token}`

---

### Tisch-Sperrzeiten (Admin, nur Online)

`GET|POST|PATCH|DELETE /api/v1/table-blocks` — blockiert Tische für Online-Verfügbarkeit in definierten Zeiträumen. Walk-ins bleiben möglich.

---

### Reservierung per Token (Gast-Ansicht)

```http
GET /api/v1/reservations/token/{token}
X-Tenant-ID: {tenant-uuid}
```

**Response 200:** Reservierung mit `guest` und optional `table`.  
**404:** Token unbekannt oder anderer Tenant.

---

## Admin-Endpunkte

Header: **`X-Tenant-ID`** + **`Authorization: Bearer {token}`**

### Dashboard-Statistiken

```http
GET /api/v1/dashboard/stats
```

**Response `data`:**

| Key | Typ | Bedeutung |
|-----|-----|-----------|
| `pending_count` | number | Offene Anfragen |
| `confirmed_today` | number | Heute bestätigt |
| `guests_today` | number | Summe Personen (pending + confirmed, heute) |
| `occupied_tables_now` | number | Aktuell belegte Tische |
| `no_show_last_7_days` | number | No-Shows letzte 7 Tage |
| `cancelled_last_7_days` | number | Stornos letzte 7 Tage |
| `utilization_percent` | number | Auslastung heute (0–100) |
| `online_vs_walkin` | object | `{ "online": n, "walkin": n }` für heute |

---

### Reservierungen (Admin)

#### Liste

```http
GET /api/v1/reservations
```

Array in `data`, sortiert nach `start_time` absteigend, inkl. `guest`, `table`.

#### Detail

```http
GET /api/v1/reservations/{id}
```

#### Aktualisieren

```http
PATCH /api/v1/reservations/{id}
Content-Type: application/json

{
  "persons": 3,
  "start_time": "2026-06-10T16:00:00.000Z",
  "notes": "Spät gekommen",
  "status": "no_show",
  "table_id": 2
}
```

| Feld | Werte / Hinweis |
|------|-----------------|
| `start_time` | ISO 8601 mit `Z` oder Offset; naive Strings ohne Zeitzone werden als UTC interpretiert |
| `status` | `pending`, `confirmed`, `cancelled`, `no_show` |
| `table_id` | nullable, muss existierender Tisch sein |

Statusänderungen erzeugen serverseitig einen **History-Eintrag**.

#### Stornieren

```http
DELETE /api/v1/reservations/{id}
```

Kein physisches Löschen – setzt `status` auf `cancelled` und versendet `BookingCancelledMail` (wenn Guest-E-Mail vorhanden).

#### Bestätigen + Tisch zuweisen

```http
PATCH /api/v1/reservations/{id}/confirm
```

- Setzt `status` auf `confirmed`
- Weist automatisch einen passenden Tisch zu (`table_id` kann `null` bleiben, wenn keiner frei ist)
- Sendet Bestätigungs-Mail

#### Walk-in

```http
POST /api/v1/reservations/walkin
Content-Type: application/json

{
  "persons": 4,
  "table_id": 1,
  "start_time": "2026-06-10T16:00:00.000Z",
  "notes": "Barplatz",
  "first_name": "Anna",
  "email": "anna@example.com"
}
```

| Feld | Pflicht |
|------|---------|
| `persons` | Ja |
| `table_id` | Nein |
| `start_time` | Nein (ISO 8601 mit `Z` oder Offset; Standard: jetzt). Naive Strings ohne Zeitzone werden als UTC interpretiert. |
| `duration_minutes` | Nein (min. 15; Standard: `default_duration`) |
| `notes`, `first_name`, `last_name`, `email`, `phone`, `allergies` | Nein |

**Response 201:** `status: "confirmed"`, `source: "walkin"`, `start_time` = übergeben oder jetzt.

---

### Tische (CRUD)

| Methode | Pfad | Beschreibung |
|---------|------|--------------|
| GET | `/api/v1/tables` | Alle Tische |
| GET | `/api/v1/tables/{id}` | Ein Tisch |
| POST | `/api/v1/tables` | Anlegen |
| PATCH | `/api/v1/tables/{id}` | Aktualisieren |
| DELETE | `/api/v1/tables/{id}` | Löschen |

**POST/PATCH Body (Auszug):**

```json
{
  "name": "Tisch 1",
  "capacity": 4,
  "is_online_bookable": true,
  "status": "active",
  "canvas_data": { "x": 100, "y": 200, "shape": "circle" }
}
```

| Feld | Werte |
|------|-------|
| `status` | `active`, `inactive` |
| `canvas_data` | Beliebiges JSON für Grundriss-Editor |

---

### Push-Subscriptions (Staff Web Push)

Staff-Geräte können sich für Web-Push-Benachrichtigungen registrieren (neue Online-Anfragen, Gast-Stornos). Erfordert VAPID-Keys (`VAPID_*` im Backend, `NUXT_PUBLIC_VAPID_PUBLIC_KEY` im Frontend).

#### Subscription speichern

```http
POST /api/v1/push-subscriptions
Content-Type: application/json

{
  "endpoint": "https://fcm.googleapis.com/fcm/send/...",
  "keys": {
    "p256dh": "...",
    "auth": "..."
  },
  "content_encoding": "aes128gcm"
}
```

#### Subscription entfernen

```http
DELETE /api/v1/push-subscriptions
Content-Type: application/json

{
  "endpoint": "https://fcm.googleapis.com/fcm/send/..."
}
```

---

### Restaurant-Einstellungen

#### Anzeigen

```http
GET /api/v1/settings
```

#### Aktualisieren

```http
PATCH /api/v1/settings
Content-Type: application/json

{
  "default_duration": 90,
  "turnover_time": 15,
  "reminder_enabled": true,
  "reminder_hours_before": 24,
  "primary_color": "#1a2b3c",
  "max_party_size": 10,
  "opening_times": { ... }
}
```

**`opening_times`-Schema** (Keys: `mon` … `sun`):

```json
{
  "mon": { "open": "11:00", "close": "22:00", "closed": false },
  "tue": { "open": "11:00", "close": "22:00", "closed": false },
  "wed": { "open": "11:00", "close": "22:00", "closed": false },
  "thu": { "open": "11:00", "close": "22:00", "closed": false },
  "fri": { "open": "11:00", "close": "23:00", "closed": false },
  "sat": { "open": "11:00", "close": "23:00", "closed": false },
  "sun": { "open": "12:00", "close": "21:00", "closed": true }
}
```

`primary_color` kann für Branding im Gast-UI genutzt werden.

---

## Domain-Modelle

### Reservation

| Feld | Typ | Beschreibung |
|------|-----|--------------|
| `id` | number | |
| `tenant_id` | uuid | |
| `table_id` | number \| null | |
| `guest_id` | number \| null | |
| `persons` | number | |
| `start_time` | ISO 8601 datetime (API: UTC mit `Z`) | |
| `end_time` | ISO 8601 datetime | Vom Server berechnet, nicht vom Client setzen |
| `status` | enum | `pending`, `confirmed`, `cancelled`, `no_show` |
| `source` | enum | `online`, `walkin` |
| `token` | uuid | Öffentlicher Gast-Link |
| `notes` | string \| null | |
| `reminder_sent` | boolean | |
| `guest` | object \| null | Relation |
| `table` | object \| null | Relation |

### Guest

Persönliche Daten kommen **entschlüsselt** aus der API – im Frontend nichts verschlüsseln.

| Feld | Beschreibung |
|------|--------------|
| `first_name`, `last_name`, `email`, `phone`, `allergies` | nullable |

### Table

| Feld | Beschreibung |
|------|--------------|
| `name` | string |
| `capacity` | number |
| `is_online_bookable` | boolean |
| `status` | `active` \| `inactive` |
| `canvas_data` | object \| null |

---

## UI-Flows

### Gast-Buchung (Schritt für Schritt)

1. `VITE_TENANT_ID` laden (Config / Build).
2. User wählt **Datum** und **Personen** → `GET /v1/availability`.
3. UI rendert Buttons nur für `data.slots[].time`.
4. Formular (Name, E-Mail, …) → `POST /v1/reservations` mit gewählter `date` + `time`.
5. Bei Erfolg: Danke-Seite oder Redirect zu  
   `{GUEST_PORTAL_URL}/reservations/{data.token}`.
6. Statusseite: `GET /v1/reservations/token/{token}` (gleicher Tenant-Header).

### Admin-Dashboard (Schritt für Schritt)

1. Login-Formular → `POST /v1/auth/login` (nur E-Mail + Passwort).
2. Token und `tenant` aus Response speichern → Admin-Requests mit Bearer + `X-Tenant-ID: tenant.id`.
3. Dashboard: `GET /v1/dashboard/stats`.
4. Reservierungsliste: `GET /v1/reservations` – Filter im UI z. B. `status === 'pending'`.
5. Detail: Pending → `PATCH /v1/reservations/{id}/confirm`.
6. Walk-in: `POST /v1/reservations/walkin`.
7. Storno: `DELETE /v1/reservations/{id}`.
8. Einstellungen / Tischplan: `GET|PATCH /v1/settings`, `GET|POST|PATCH /v1/tables`.
9. Logout: `POST /v1/auth/logout` + Token löschen.

---

## Fehlerbehandlung

| Situation | Empfehlung UI |
|-----------|----------------|
| 422 + `errors` | Feldfehler unter Inputs anzeigen |
| 422 Slot-Message | „Zeit nicht mehr verfügbar“ + Availability neu laden |
| 400 fehlender Tenant | Konfigurationsfehler (Entwickler/Deploy) |
| 403 | Token verwerfen, Login anzeigen |
| 404 | „Nicht gefunden“ |
| 429 | „Zu viele Anfragen“, Retry-Button, Debounce |

**Race Condition:** Zwischen `availability` und `POST reservations` kann ein Slot weg sein – Fehlermeldung anzeigen und Slots aktualisieren.

---

## CORS (Backend-Setup)

Wenn Frontend und API auf **verschiedenen Origins** laufen (z. B. `localhost:5173` → `localhost:8000`), muss das Backend CORS erlauben.

Aktuell liegt keine projekteigene `config/cors.php` vor. DevOps/Backend soll ausführen:

```bash
php artisan config:publish cors
```

Dann in `config/cors.php` z. B.:

- `paths` → `['api/*']`
- `allowed_origins` → Frontend-URL(s)
- `supports_credentials` → `false` (Bearer Token, keine Cookies)

Das ist **keine** Frontend-Aufgabe, aber ohne CORS schlagen Browser-Requests fehl.

---

## Checkliste Go-Live

- [ ] `VITE_API_BASE_URL` zeigt auf Produktions-API (HTTPS)
- [ ] `VITE_TENANT_ID` pro Restaurant korrekt
- [ ] `GUEST_PORTAL_URL` / `VITE_GUEST_PORTAL_URL` stimmen mit Gast-Routes überein
- [ ] Admin-Token nicht in URL-Parametern
- [ ] Availability-Calls debounced (Rate-Limit 10/min)
- [ ] CORS für Produktions-Frontend-Origin freigeschaltet
- [ ] Fehlerzustände (403, 422, 429) im UI getestet

---

## TypeScript-Typen (Anhang)

```typescript
export type ReservationStatus = 'pending' | 'confirmed' | 'cancelled' | 'no_show';
export type ReservationSource = 'online' | 'walkin';
export type TableStatus = 'active' | 'inactive';

export interface ApiEnvelope<T> {
  success: boolean;
  data?: T;
  message?: string;
  errors?: Record<string, string[]>;
}

export interface AvailabilitySlot {
  time: string; // "HH:mm"
  available_tables: number;
}

export interface Guest {
  id: number;
  first_name: string | null;
  last_name: string | null;
  email: string | null;
  phone: string | null;
  allergies: string | null;
}

export interface Table {
  id: number;
  tenant_id: string;
  name: string;
  capacity: number;
  is_online_bookable: boolean;
  status: TableStatus;
  canvas_data: Record<string, unknown> | null;
}

export interface Reservation {
  id: number;
  tenant_id: string;
  table_id: number | null;
  guest_id: number | null;
  persons: number;
  start_time: string;
  end_time: string;
  status: ReservationStatus;
  source: ReservationSource;
  token: string;
  notes: string | null;
  reminder_sent: boolean;
  guest?: Guest | null;
  table?: Table | null;
}

export interface OpeningDay {
  open: string;
  close: string;
  closed: boolean;
}

export interface RestaurantSettings {
  id: number;
  tenant_id: string;
  default_duration: number;
  turnover_time: number;
  reminder_enabled: boolean;
  reminder_hours_before: number;
  opening_times: Record<'mon' | 'tue' | 'wed' | 'thu' | 'fri' | 'sat' | 'sun', OpeningDay>;
  primary_color: string;
  max_party_size: number;
}

export interface DashboardStats {
  pending_count: number;
  confirmed_today: number;
  guests_today: number;
  occupied_tables_now: number;
  no_show_last_7_days: number;
  cancelled_last_7_days: number;
  utilization_percent: number;
  online_vs_walkin: { online: number; walkin: number };
}

export interface LoginTenant {
  id: string;
  name: string;
  slug: string;
}

export interface LoginResponse {
  token: string;
  user: { id: number; name: string; email: string };
  tenant: LoginTenant;
}
```

---

## Endpunkt-Übersicht (Quick Reference)

| Methode | Pfad | Auth |
|---------|------|------|
| POST | `/v1/auth/login` | – |
| POST | `/v1/auth/logout` | Admin |
| GET | `/v1/availability` | Public |
| POST | `/v1/reservations` | Public |
| GET | `/v1/reservations/token/{token}` | Public |
| GET | `/v1/reservations` | Admin |
| GET | `/v1/reservations/{id}` | Admin |
| PATCH | `/v1/reservations/{id}` | Admin |
| DELETE | `/v1/reservations/{id}` | Admin |
| PATCH | `/v1/reservations/{id}/confirm` | Admin |
| POST | `/v1/reservations/walkin` | Admin |
| GET/POST | `/v1/tables` | Admin |
| GET/PATCH/DELETE | `/v1/tables/{id}` | Admin |
| GET/PATCH | `/v1/settings` | Admin |
| POST/DELETE | `/v1/push-subscriptions` | Admin |
| GET | `/v1/dashboard/stats` | Admin |

*Public = `X-Tenant-ID` only. Admin = `X-Tenant-ID` + Bearer token.*
