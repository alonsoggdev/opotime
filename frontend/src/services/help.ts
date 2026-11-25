import { apiFetch } from './api'
import type { Faq } from '../types'

export function getFaqs() {
  return apiFetch<{ faqs: Faq[] }>('/faqs')
}

export function sendSupportMessage(data: { subject: string; body: string; type?: 'message' | 'report' | 'bug' }) {
  return apiFetch<{ message: string }>('/messages', {
    method: 'POST',
    body: JSON.stringify(data),
  })
}
