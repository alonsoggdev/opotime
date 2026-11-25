import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'

export default defineConfig({
  // La app se sirve en https://opotime.com/app/
  base: '/app/',
  plugins: [
    react(),
    tailwindcss(),
  ],
})
