import { create } from 'zustand'

// Hueco de la pantalla de resultado de un test donde la sesión libre pregunta qué hacer después (ver FreeTimer).
// Aparte de appStore porque no se guarda.
export const useTestResultStore = create<{ slot: HTMLElement | null; setSlot: (slot: HTMLElement | null) => void }>()((set) => ({
  slot: null,
  setSlot: (slot) => set({ slot }),
}))
