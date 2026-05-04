// https://nuxt.com/docs/api/configuration/nuxt-config
import svgo from 'vite-plugin-svgo'

export default defineNuxtConfig({
  compatibilityDate: '2025-07-15',
  devtools: { enabled: true },

  app: {
    head: {
      link: [
        { rel: 'preload', href: '/fonts/Montserrat/Montserrat-Variable-wght.woff2', as: 'font', type: 'font/woff2', crossorigin: 'anonymous' }
      ]
    }
  },

  modules: [
    '@nuxtjs/tailwindcss',
    '@nuxt/eslint',
    'v-wave/nuxt',
    '@vueuse/nuxt'
  ],

  tailwindcss: {
    configPath: '@/tailwind.config.ts'
  },

  css: [
    'modern-normalize/modern-normalize.css',
    'vue-final-modal/style.css',
    '@/assets/styles/tailwind.css'
  ],

  vite: {
    plugins: [svgo()]
  }
})
