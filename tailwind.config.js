/**
 * Tailwind build config. Rebuild assets/css/tailwind.css after changing classes:
 *   npm install
 *   npm run build:css
 * (or set TAILWIND_CDN = true in config.php while designing — no build needed)
 */
module.exports = {
  content: ['./*.php', './partials/**/*.php', './controler/**/*.php', './assets/js/**/*.js'],
  safelist: [
    { pattern: /(bg|border|text)-(rose|emerald|amber|sky)-(50|200|800)/ },
  ],
  theme: {
    extend: {
      fontFamily: {
        sans: ['Inter', 'sans-serif'],
        display: ['"Plus Jakarta Sans"', 'sans-serif'],
      },
    },
  },
  plugins: [require('@tailwindcss/forms')],
};
