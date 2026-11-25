import { assetUrl } from '../basePath'
// Notificaciones de navegador para los cambios de fase del pomodoro

export type NotifyPermission = NotificationPermission | 'unsupported'

export function notificationPermission(): NotifyPermission {
  return typeof Notification === 'undefined' ? 'unsupported' : Notification.permission
}

// Debe llamarse desde un gesto del usuario (un clic), si no el navegador la ignora
export async function requestNotificationPermission(): Promise<NotifyPermission> {
  if (typeof Notification === 'undefined') return 'unsupported'
  if (Notification.permission !== 'default') return Notification.permission
  try {
    return await Notification.requestPermission()
  } catch {
    return Notification.permission
  }
}

export function notify(title: string, body: string) {
  if (notificationPermission() !== 'granted') return
  try {
    const n = new Notification(title, {
      body,
      icon: assetUrl('assets/img/logo-clean.svg'),
      // Una sola notificación viva: la nueva sustituye a la anterior
      tag: 'opotime-pomodoro',
    })
    n.onclick = () => { window.focus(); n.close() }
  } catch {
    // Algunos navegadores móviles solo permiten notificaciones desde un service worker
  }
}
