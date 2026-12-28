/**
 * Tailwind build config. Rebuild assets/css/tailwind.css after changing classes:
 *   npm install
 *   npm run build:css
 * (or set TAILWIND_CDN = true in config.php while designing — no build needed)
 *
 * IRIA 2028 theme (iria2028.com): the "emerald", "amber" and "slate" scales are
 * re-mapped to the conference turquoise, saffron and royal blue, so every page follows the theme.
 *   --royal #0B4FA2  --royal-deep #072F6B  --dark #06265A  --turquoise #12B5C5
 *   --turquoise-deep #0A8E9C  --saffron #F7941D  --magenta #D81B60  --ivory #FFF9F1
 *   --ink #0F2A4D  --muted #5A6B85  --border #F0E3CC
 */
const theme = {
  emerald: { 50: '#e8f8fa', 100: '#c9eef2', 200: '#98dee6', 300: '#5ccad6', 400: '#12b5c5', 500: '#0e9fae', 600: '#0a8e9c', 700: '#0a7480', 800: '#0c5d67', 900: '#0d4d55', 950: '#053238' },
  amber:   { 50: '#fff6ea', 100: '#ffe9cc', 200: '#ffd199', 300: '#fcb75c', 400: '#f9a43a', 500: '#f7941d', 600: '#e07a0c', 700: '#b95e0b', 800: '#934a10', 900: '#783e11', 950: '#452005' },
  slate:   { 50: '#fff9f1', 100: '#f8f1e6', 200: '#f0e3cc', 300: '#e2d2b6', 400: '#8a98ae', 500: '#5a6b85', 600: '#45577a', 700: '#2b4166', 800: '#0f2a4d', 900: '#072f6b', 950: '#06265a' },
  gold:    { DEFAULT: '#f7941d', 100: '#ffe7a3', 600: '#e07a0c' },
  navy:    { DEFAULT: '#0b4fa2', dark: '#06265a', deep: '#072f6b', hero: '#0b4fa2' },
  royal: { DEFAULT: '#0b4fa2', deep: '#072f6b' },
  turquoise: { DEFAULT: '#12b5c5', deep: '#0a8e9c' },
  saffron: '#f7941d',
  magenta: '#d81b60',
  ivory: '#fff9f1',
};

module.exports = {
  content: ['./*.php', './partials/**/*.php', './controler/**/*.php', './admin/**/*.php', './assets/js/**/*.js'],
  safelist: [
    'bg-brand-gradient',
    { pattern: /(bg|border|text)-(rose|emerald|amber|sky)-(50|200|800)/ },
  ],
  theme: {
    extend: {
      colors: theme,
      fontFamily: {
        sans: ['Poppins', 'Montserrat', 'system-ui', 'sans-serif'],
        display: ['"Playfair Display"', 'Lora', 'Georgia', 'serif'],
      },
    },
  },
  plugins: [require('@tailwindcss/forms')],
};
module.exports.iriaTheme = theme;
