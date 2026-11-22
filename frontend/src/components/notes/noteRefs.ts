import { useMemo } from 'react'
import { useQuery } from '@tanstack/react-query'
import { getSchema } from '@tiptap/core'
import { Node as PMNode } from '@tiptap/pm/model'
import { fetchAnnex } from '../../services/annexes'
import { fetchNote } from '../../services/notes'
import type { AnnexSummary, NoteDoc, NoteRef, UserTopic } from '../../types'
import { buildReadOnlyExtensions } from './extensions'

export interface RefInfo {
  title: string
  // Qué es y de dónde cuelga («Apunte · Bloque I», «Anexo · Tema 3»)
  eyebrow: string
  icon: string
}

// Título y descripción legibles de un tema o anexo
export function describeRef(ref: NoteRef, topics: UserTopic[], annexes: AnnexSummary[]): RefInfo {
  if (ref.kind === 'topic') {
    const topic = topics.find((t) => Number(t.topic_id) === ref.id)
    return {
      title: topic ? `T${topic.topic_number} · ${topic.title}` : 'Tema eliminado',
      eyebrow: `Apunte${topic?.category ? ` · ${topic.category}` : ''}`,
      icon: 'description',
    }
  }
  const annex = annexes.find((a) => a.id === ref.id)
  const parent = annex?.topic_id ? topics.find((t) => Number(t.topic_id) === annex.topic_id) : null
  return {
    title: annex?.title ?? 'Anexo eliminado',
    eyebrow: parent ? `Anexo · Tema ${parent.topic_number}` : 'Anexo',
    icon: 'menu_book',
  }
}

// Documento (JSON del editor) de un tema o anexo, con caché corta para que las previsualizaciones sean instantáneas
export function useNoteDoc(ref: NoteRef | null) {
  return useQuery({
    queryKey: ['notes', 'doc', ref?.kind, ref?.id],
    enabled: ref !== null,
    staleTime: 15_000,
    queryFn: async (): Promise<NoteDoc | null> => {
      if (!ref) return null
      return ref.kind === 'topic' ? (await fetchNote(ref.id)).note.content : (await fetchAnnex(ref.id)).annex.content
    },
  })
}

let schema: ReturnType<typeof getSchema> | null = null

// Documento de ProseMirror a partir del JSON guardado (null si no encaja con el esquema)
export function useProseDoc(content: NoteDoc | null | undefined): PMNode | null {
  return useMemo(() => {
    if (!content) return null
    try {
      schema ??= getSchema(buildReadOnlyExtensions())
      return PMNode.fromJSON(schema, content)
    } catch {
      return null
    }
  }, [content])
}
