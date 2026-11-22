import { ApiError, apiFetch } from './api'
import type { Annex, AnnexSummary, NoteDoc, NoteMeta } from '../types'

export async function fetchAnnexes(): Promise<{ annexes: AnnexSummary[] }> {
  return apiFetch<{ annexes: AnnexSummary[] }>('/annexes')
}

export async function fetchAnnex(id: number): Promise<{ annex: Annex }> {
  return apiFetch<{ annex: Annex }>(`/annexes/${id}`)
}

export async function createAnnex(payload: { title: string; topic_id?: number | null }): Promise<{ annex: Annex }> {
  return apiFetch<{ annex: Annex }>('/annexes', { method: 'POST', body: JSON.stringify(payload) })
}

export async function updateAnnex(id: number, payload: { title?: string; topic_id?: number | null }): Promise<{ annex: Annex }> {
  return apiFetch<{ annex: Annex }>(`/annexes/${id}`, { method: 'PUT', body: JSON.stringify(payload) })
}

export async function deleteAnnex(id: number): Promise<void> {
  await apiFetch<unknown>(`/annexes/${id}`, { method: 'DELETE' })
}

// Mismo contrato que saveNote: devuelve { note } y, ante un conflicto, un ApiError 409 cuyo payload es { note }
export async function saveAnnexContent(
  id: number,
  payload: { content: NoteDoc; revision: number; force?: boolean },
  options: { keepalive?: boolean } = {},
): Promise<{ note: NoteMeta }> {
  try {
    const res = await apiFetch<{ annex: { revision: number; word_count: number; updated_at: string } }>(`/annexes/${id}/content`, {
      method: 'PUT',
      body: JSON.stringify(payload),
      keepalive: options.keepalive,
    })
    return { note: { topic_id: id, ...res.annex } }
  } catch (error) {
    if (error instanceof ApiError && error.status === 409) {
      const annex = (error.payload as { annex?: Annex } | null)?.annex
      throw new ApiError(error.message, 409, { note: annex ? { ...annex, topic_id: id } : null })
    }
    throw error
  }
}
