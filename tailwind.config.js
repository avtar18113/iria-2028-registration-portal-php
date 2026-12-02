/**
 * Tailwind build config. Rebuild assets/css/tailwind.css after changing classes:
 *   npm install
 *   npm run build:css
 * (or set TAILWIND_CDN = true in config.php while designing — no build needed)
 *
 * IRIA 2028 theme (iria2028.com): the "emerald", "amber" and "slate" scales are
 * re-mapped to the conference teal, coral and navy, so every page follows the theme.
 *   --navy #092c42  --dark #082637  --teal #087d8a  --coral #f59a63
 *   --gold #e0ae68  --cream #f7f8f4  --ink #12334c  --muted #607683  --border #e0e7e8
 */
const theme = {
  emerald: { 50: '#e9f6f7', 100: '#cdecef', 200: '#a0d9df', 300: '#66bfc8', 400: '#2fa1ad', 500: '#138d99', 600: '#087d8a', 700: '#076977', 800: '#09555f', 900: '#0b454e', 950: '#052c33' },
  amber:   { 50: '#fef6ef', 100: '#fde8d8', 200: '#fbcfb0', 300: '#f8b688', 400: '#f7a875', 500: '#f59a63', 600: '#e47d42', 700: '#bf6331', 800: '#974e2a', 900: '#7a4124', 950: '#421f10' },
  slate:   { 50: '#f7f8f4', 100: '#eef2f1', 200: '#e0e7e8', 300: '#c8d4d7', 400: '#92a5ae', 500: '#607683', 600: '#4a6272', 700: '#2e4a5d', 800: '#12334c', 900: '#092c42', 950: '#082637' },
  gold:    { DEFAULT: '#e0ae68', 100: '#f8ecd9', 600: '#c8924a' },
  navy:    { DEFAULT: '#092c42', dark: '#082637', hero: '#07384c' },
};

module.exports = {
  content: ['./*.php', './partials/**/*.php', './controler/**/*.php', './assets/js/**/*.js'],
  safelist: [
    { pattern: /(bg|border|text)-(rose|emerald|amber|sky)-(50|200|800)/ },
  ],
  theme: {
    extend: {
      colors: theme,
      fontFamily: {
        sans: ['"DM Sans"', 'sans-serif'],
        display: ['Manrope', 'sans-serif'],
      },
    },
  },
  plugins: [require('@tailwindcss/forms')],
};
module.exports.iriaTheme = theme;
