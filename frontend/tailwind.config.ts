/** @type {import('tailwindcss').Config} */
export default {
  content: [
    '@/components/**/*.{vue,js,ts}',
    '@/layouts/**/*.vue',
    '@/pages/**/*.vue',
    '@/app.vue'
  ],
  theme: {
    screens: {
      xs: '320px',
      sm: '468px',
      md: '768px',
      lg: '1024px',
      xl: '1280px',
      '2xl': '1440px'
    },
    extend: {
      colors: {
        primary: '#735BF2',
        secondary: '#a85dec',
        white: '#ffffff'
        // accent: '#ff6a3d',
      }
      // boxShadow: {
      //   soft: '0 4px 20px rgba(0,0,0,0.05)',
      //   card: '0 8px 30px rgba(0,0,0,0.08)',
      //   glow: '0 0 20px rgba(102,126,234,0.4)',
      // }
    }
  },
  plugins: []
}

