# CLAUDE.md — fitness_buddy

Personal fitness/workout app. **React + Vite** frontend deployed to GitHub Pages
with a custom domain (`CNAME`), backed by a small PHP service on Google Cloud
Run (moved from one.com in December 2026). The same service is used by **Health Buddy** (`labanos-projects/health_buddy`). Uses Google **Gemini** to generate exercise
illustrations and the **Rive** runtime for animated motion graphics.

## Stack
- **Frontend:** React 19 + Vite (`package.json`, `vite.config.js`, `eslint.config.js`). Source under `src/`. Entry: `index.html`.
- **Build/run:**
  - `npm run dev` — local dev server
  - `npm run build` — production build
  - `npm run lint` — ESLint
- **Backend:** `php/` in a container (`docker/Dockerfile`) on Cloud Run: `fitness-buddy-staging` and `fitness-buddy-prod`
  (`https://fitness-buddy-prod-nqmkadep6q-ew.a.run.app`). Endpoints: `compose-workout.php`, `auto-illustrate.php`, `image.php`,
  `illustrations.php` (list); shared code in `lib.php`. All public, no logins; the two that cost money have daily limits.
- **No database.** Pictures are JPEG files in the bucket `labanos-platform-fitness-buddy-<env>-files`, mounted at `/data`.
- **Privacy:** never store or log what people type in the composer.
- **Default branch:** `main`.
- **Deploy:** push to `main`: website → GitHub Pages; `php/`, `docker/` → `cloud-run.yml` (staging, test, then prod).
  Infrastructure: `labanos-platform/infra/fitness_buddy.tf`. The Gemini key is the GitHub secret `GEMINI_API_KEY`, copied to
  Secret Manager by the deploy.

## Notable dependencies
- `@rive-app/react-canvas` — Rive animation runtime
- `nosleep.js` — keeps screen awake during workouts
- `react` / `react-dom` v19, `vite` v7

See `RIVE_GUIDE.md` for the Rive integration notes.

## Environment variables
- `VITE_API_BASE` — other backend than the live one, for local work (default in `src/api.js`)

## File layout
- `src/` — React source, `public/` — static assets
- `php/` — backend, `docker/` — its container
- `tools/` — one-off copy of the pictures from one.com (`sync-pictures.yml`)
- `IDEAS.md`, `PROGRESS.md`, `RIVE_GUIDE.md` — design/progress docs (PROGRESS.md describes the old one.com setup)

## Conventions
- PHP endpoints start with `require lib.php` + `start('GET'|'POST')` and answer JSON with `answer()`. Open CORS.
- React 19 + Vite — keep imports ESM, prefer functional components and hooks.
- ESLint is configured; run `npm run lint` before pushing.

## Working agreements
- **Branch & PR flow:** I branch from `main` as `claude/<short-topic>`, commit small focused changes, open a PR, and wait for your review. I never push directly to `main`.
- **Issues:** if I find something worth doing but out of scope, I open a GitHub issue.
- **PROGRESS.md / IDEAS.md / TODO.md:** I read them at the start of any non-trivial session. PROGRESS.md captures what's been built; IDEAS.md is the backlog of unbuilt ideas.

## Quick start for me
1. Read `PROGRESS.md` and `IDEAS.md` for current state.
2. For backend tasks, start in `php/lib.php`.
3. For frontend tasks, `src/` is the source; `npm run dev` for local.
4. Open a branch from `main`, make the change, push, open a PR.
