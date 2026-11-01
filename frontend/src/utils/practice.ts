import { navigate } from '../router'

// Lleva a "Nuevo test" con estos temas ya marcados (test de repaso que propone Oppy)
export function practiceTopics(topicIds: number[]) {
  navigate(`/tests?practice=${topicIds.join(',')}`)
}
