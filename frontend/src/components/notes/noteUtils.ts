// Utilidades sueltas del editor de apuntes

const MD_PATTERNS = [
  /^\s{0,3}#{1,6}\s+\S/m, // títulos
  /^\s*[-*+]\s+\S/m, // viñetas
  /^\s*\d+[.)]\s+\S/m, // lista numerada
  /^\s*>\s+\S/m, // cita
  /^\s*```/m, // bloque de código
  /\*\*[^*\n]+\*\*/, // negrita
  /^\s*\|.+\|\s*$/m, // tabla
  /^\s*- \[[ xX]\]\s/m, // tareas
]

// ¿El texto pegado parece Markdown (p. ej. una respuesta de ChatGPT o apuntes de Obsidian)?
export function looksLikeMarkdown(text: string): boolean {
  if (text.length < 4) return false
  const hits = MD_PATTERNS.filter((re) => re.test(text)).length
  // Un solo indicio en una línea suelta (como "- hola") es demasiado poco para convertir
  return hits >= 2 || (hits === 1 && text.includes('\n'))
}

// Las imágenes se guardan dentro del documento: se reducen para que no lo hagan enorme
const MAX_IMAGE_SIDE = 1400
const MAX_IMAGE_BYTES = 600_000

export async function compressImage(file: File): Promise<string | null> {
  if (!file.type.startsWith('image/')) return null

  const bitmap = await createImageBitmap(file).catch(() => null)
  if (!bitmap) return null

  const scale = Math.min(1, MAX_IMAGE_SIDE / Math.max(bitmap.width, bitmap.height))
  const canvas = document.createElement('canvas')
  canvas.width = Math.max(1, Math.round(bitmap.width * scale))
  canvas.height = Math.max(1, Math.round(bitmap.height * scale))
  const ctx = canvas.getContext('2d')
  if (!ctx) return null
  // Fondo blanco para que los PNG transparentes no se vean negros al pasar a JPEG
  ctx.fillStyle = '#ffffff'
  ctx.fillRect(0, 0, canvas.width, canvas.height)
  ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height)
  bitmap.close()

  for (const quality of [0.85, 0.7, 0.55]) {
    const dataUrl = canvas.toDataURL('image/jpeg', quality)
    // 4/3: tamaño aproximado de los bytes reales a partir del base64
    if ((dataUrl.length * 3) / 4 <= MAX_IMAGE_BYTES) return dataUrl
  }

  return null
}

export function readingMinutes(words: number): number {
  return Math.max(1, Math.round(words / 220))
}

export function relativeTime(iso: string | null): string {
  if (!iso) return ''
  const date = new Date(iso.replace(' ', 'T'))
  const seconds = Math.round((Date.now() - date.getTime()) / 1000)
  if (seconds < 45) return 'ahora mismo'
  const minutes = Math.round(seconds / 60)
  if (minutes < 60) return `hace ${minutes} min`
  const hours = Math.round(minutes / 60)
  if (hours < 24) return `hace ${hours} h`
  const days = Math.round(hours / 24)
  if (days < 30) return `hace ${days} ${days === 1 ? 'día' : 'días'}`
  return new Intl.DateTimeFormat('es-ES', { day: 'numeric', month: 'short', year: 'numeric' }).format(date)
}

export const isMac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform)
export const MOD = isMac ? '⌘' : 'Ctrl'

export const normalizeText = (s: string) => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '')

export function topicMatches(topic: { title: string; topic_number: number }, query: string): boolean {
  const q = normalizeText(query.trim())
  if (!q) return true
  return normalizeText(topic.title).includes(q) || String(topic.topic_number) === q || normalizeText(`tema ${topic.topic_number}`).includes(q)
}

