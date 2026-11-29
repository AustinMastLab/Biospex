# Frontend Build (BIOSPEX)

- This project builds assets with Vite (`vite.config.js`, `laravel-vite-plugin`) and yarn. Blade views load them with `@vite(...)`.
- `yarn build` writes `public/build`; `yarn dev` runs the dev server. If the user doesn't see a frontend change reflected in the UI, they may need to run `yarn build` or `yarn dev`. Ask them.
- The scripts are ES modules. There is no jQuery and no Bootstrap JavaScript (Bootstrap 4 is CSS only, from its Sass): browser-only interactions use Alpine (bundled with Livewire), anything that talks to the server uses Livewire, and small helpers are plain JavaScript. The few libraries pages call directly are globals set by `resources/js/front-globals.js` (e.g. `ConfettiGenerator`); an inline `<script>` in a Blade view that uses one while the page loads must be `type="module"`, so it runs after the bundles.

