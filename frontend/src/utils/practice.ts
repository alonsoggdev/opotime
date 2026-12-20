import { navigate } from '../navigation'

// Lleva a "Nuevo test" con estos temas ya marcados (test de repaso que propone Oppy)
export function practiceTopics(topicIds: number[]) {
  navigate(`/tests?practice=${topicIds.join(',')}`)
}

// Abre directamente un test (p. ej. el que ha preparado el asistente de IA)
export function openTestInApp(testId: number) {
  navigate(`/tests?open=${testId}`)
}
