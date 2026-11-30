# Comparisons

This framework isn't trying to replace anyone. It makes a few different trade-offs about server-driven interactivity. Read this table before choosing.

::: info Where we stand
This describes each framework's **common default usage**. Every one of them has extensions or settings that change its behavior; their official docs are the authority.
:::

## Everything in one table

| | This framework | Livewire | htmx | Hotwire (Turbo + Stimulus) | Inertia | SPA + JSON API |
|---|---|---|---|---|---|---|
| Rendering | Server (Blade) | Server (Blade) | Server | Server | Client (React/Vue/Svelte) | Client |
| Interaction state | Business state in server cache (uuid); UI state in client memory | Snapshot round-trips on every request | Mostly in the DOM | Mostly in the DOM / Stimulus | Client component state | Client store |
| Updates | Replace `innerHTML`, no diff | Morph (diff) | Swap (innerHTML by default; morph via extension) | Frames / Streams replace sections; morph since Turbo 8 | Virtual DOM | Virtual DOM |
| What the browser can call | Only `#[Computable]` methods | A component's public methods | Any URL | Any URL | Routes | API endpoints |
| What the server can make the browser do | Named action table (no eval) | `$this->js()` etc. | Events via response headers | Turbo Stream actions + Stimulus | Return props | Up to the front end |
| Error handling | Fixed kinds, one front-end handler | Validation built in, rest custom | Custom | Custom | Validation built in, rest custom | Custom per module |
| Front-end JS you write | Zero at module level | Little | Little | Stimulus controllers | The whole UI | The whole UI |
| Ecosystem | None (experimental, lives in this app) | Large | Large | Large | Large | Largest |

## When to choose this one

- Back offices, admin panels, business systems heavy on forms and wizards.
- You want "the most the browser can do" to be a list you can read in full.
- The team is mainly PHP and doesn't want to maintain a second front-end framework.

## When not to

- You need a mature ecosystem, packages and community answers → Livewire / Hotwire / Inertia.
- Highly interactive, offline, real-time collaboration → SPA.
- Content pages where SEO matters most → plain server rendering.

## Individual comparisons

- [vs Livewire](./livewire): the closest alternative; the differences are state round-trips and exposed surface.
- [vs htmx / Hotwire](./htmx-hotwire): also HTML over the wire; the differences are where state lives and how the server directs the browser.
- [vs Inertia / SPA + API](./spa): two paths with rendering in completely different places.
