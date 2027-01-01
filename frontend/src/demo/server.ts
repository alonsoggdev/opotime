import changelog from '../data/changelog.json'
import { ApiError } from '../services/api'
import type { DailySession, SessionTopic, StudyTopic } from '../services/dailySession'
import type { OppyFailedQuestion, OppyState, OppyTopicStat, TestInsights } from '../services/oppy'
import type { DayType, PlanDay, StudyPlan } from '../services/studyPlan'
import type { ReviewHistoryEntry } from '../services/topicReviews'
import type {
  AnswerResult, Exam, NoteDoc, NoteNode, Question, TestAttempt, TestDetail, TestMode, TestStats, TestTopicSummary, User, UserTopic,
} from '../types'
import { BLOCKS, DAYS_TO_EXAM, DEMO_EMAIL, DEMO_PROCESS, FAQS, NOTES, PAST_TESTS, PLAN_START, TOPICS } from './data'
import { DEMO_BLOCKED_EVENT, DEMO_STATE_KEY } from './mode'

// Servidor de la demo: responde en el navegador a las mismas rutas que la API. Solo implementa lo que hace falta
// para probar la app (estudiar, hacer tests, apuntes…); el resto avisa de que hay que crear una cuenta.
// Las reglas son una versión reducida de las del servidor (SM2Service, DailySessionService, StudyInsightsService).

const EXAM_ID = 900001
const USER_ID = 900001
// Los ids de los temas van muy por encima de los reales para no confundirse con el último apunte abierto
const TOPIC_BASE = 900000
const PENALTY = 0.25
const MIN_QUESTIONS_PER_TOPIC = 3
const QUESTIONS_PER_REVIEW_TOPIC = 4
const BLOCKED_MESSAGE = 'En la demo esto no se puede cambiar. Crea tu cuenta gratis para usarlo.'

// ── Fechas ────────────────────────────────────────────────────────────────────

const pad = (n: number) => String(n).padStart(2, '0')
const dayKey = (d: Date) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`

// Día a `offset` días de hoy, al mediodía (evita saltos por el cambio de hora)
function dateAt(offset: number): Date {
  const d = new Date()
  d.setHours(12, 0, 0, 0)
  d.setDate(d.getDate() + offset)
  return d
}

// "YYYY-MM-DD HH:MM:SS" en UTC, como la API
const toStamp = (d: Date) => d.toISOString().slice(0, 19).replace('T', ' ')
const stampAt = (offset: number) => toStamp(dateAt(offset))
const stampDay = (stamp: string) => dayKey(new Date(stamp.replace(' ', 'T') + 'Z'))
const today = () => dayKey(new Date())
const isToday = (stamp: string | null) => stamp !== null && stampDay(stamp) === today()

function daysBetween(from: string, to: string): number {
  return Math.round((Date.parse(to) - Date.parse(from)) / 86_400_000)
}

// ── Estado ────────────────────────────────────────────────────────────────────

interface StoredAnswer { question_id: number; selected: number[]; possible: number[]; result: AnswerResult | null }
interface StoredTest { test: TestAttempt; answers: StoredAnswer[]; summary: TestTopicSummary[] }
interface StoredNote { content: NoteDoc | null; revision: number; updated_at: string }

interface State {
  day: string
  nextId: number
  history: Record<number, ReviewHistoryEntry[]>
  tests: StoredTest[]
  activity: Record<string, { minutes: number; sessions: number }>
  running: Record<number, { started_at: string; topic_id: number | null }>
  preferences: Record<string, string>
  notes: Record<number, StoredNote>
  todayTopics: number[]
  days: Record<string, { note?: string; status?: 'done' | 'skipped' }>
  oppyRead: boolean
}

// Generador fijo: la demo sale igual para todo el mundo
function seeded(seed: number): () => number {
  let s = seed
  return () => {
    s = (s * 16807) % 2147483647
    return s / 2147483647
  }
}

function shuffled<T>(items: T[], random: () => number = Math.random): T[] {
  const out = [...items]
  for (let i = out.length - 1; i > 0; i--) {
    const j = Math.floor(random() * (i + 1))
    ;[out[i], out[j]] = [out[j], out[i]]
  }
  return out
}

const topicId = (number: number) => TOPIC_BASE + number
const topicData = new Map(TOPICS.map((t) => [topicId(t.number), t]))
const blockName = (id: number) => BLOCKS.find((b) => b.id === id)?.name ?? null

interface BankQuestion { id: number; topic: number; statement: string; explanation: string; options: { id: number; text: string; correct: boolean }[] }

const BANK: BankQuestion[] = (() => {
  const random = seeded(7)
  return TOPICS.flatMap((t) => (t.questions ?? []).map(([statement, explanation, ...options], i) => {
    const id = topicId(t.number) * 100 + i + 1
    return {
      id, topic: topicId(t.number), statement, explanation,
      options: shuffled(options.map((text, j) => ({ id: id * 10 + j, text, correct: j === 0 })), random),
    }
  }))
})()
const bankById = new Map(BANK.map((q) => [q.id, q]))
const questionsOf = (topic: number) => BANK.filter((q) => q.topic === topic)

function newTest(id: number, mode: TestMode, questionIds: number[], minutes: number | null, at: string): StoredTest {
  return {
    test: {
      id, user_id: USER_ID, exam_id: EXAM_ID, mode, title: null, question_count: questionIds.length, duration_minutes: minutes,
      penalty: String(PENALTY), status: 'in_progress', correct_count: null, wrong_count: null, blank_count: null, score: null,
      started_at: at, completed_at: null, created_at: at, updated_at: at,
    },
    answers: questionIds.map((question_id) => ({ question_id, selected: [], possible: [], result: null })),
    summary: [],
  }
}

function grade(stored: StoredTest, at: string) {
  for (const a of stored.answers) {
    const correct = bankById.get(a.question_id)!.options.filter((o) => o.correct).map((o) => o.id)
    a.result = a.selected.length === 0 ? 'blank'
      : a.selected.length === correct.length && correct.every((id) => a.selected.includes(id)) ? 'correct' : 'wrong'
  }
  const count = (result: AnswerResult) => stored.answers.filter((a) => a.result === result).length
  const net = count('correct') - count('wrong') * PENALTY
  Object.assign(stored.test, {
    status: 'completed', completed_at: at, updated_at: at,
    correct_count: count('correct'), wrong_count: count('wrong'), blank_count: count('blank'),
    score: Math.max(0, (net / stored.answers.length) * 10).toFixed(2),
  } satisfies Partial<TestAttempt>)
}

function initialState(): State {
  const random = seeded(20261)
  const state: State = {
    day: today(),
    // Distinto en cada visita: el navegador guarda las respuestas de los tests a medias por su id
    nextId: Math.floor(Date.now() / 1000),
    history: {}, tests: [], activity: {}, running: {}, notes: {}, days: {}, oppyRead: false,
    preferences: {
      initial_progress_done: '1', study_by_blocks: '0', daily_topics_goal: '2', pomodoro_enabled: '1', email_daily_digest: '0',
      study_minutes: JSON.stringify({ 1: 120, 2: 120, 3: 120, 4: 120, 5: 120, 6: 120, 7: 120 }),
      last_seen_version: changelog[0].version,
    },
    todayTopics: [topicId(8), topicId(9)],
  }
  for (const t of TOPICS) {
    if (t.reviews) {
      state.history[topicId(t.number)] = t.reviews.map(([ago, score, interval]) => ({
        reviewed_at: stampAt(-ago), performance_score: score, interval_days: interval, source: 'test',
      }))
    }
  }
  for (const past of PAST_TESTS) {
    const ids = past.topics.flatMap((n) => shuffled(questionsOf(topicId(n)), random).slice(0, past.perTopic).map((q) => q.id))
    const stored = newTest(state.nextId++, 'topics', shuffled(ids, random), ids.length, stampAt(-past.daysAgo))
    for (const a of stored.answers) {
      const q = bankById.get(a.question_id)!
      const right = random() < (topicData.get(q.topic)?.skill ?? 0.7)
      const options = q.options.filter((o) => o.correct === right)
      // De los fallos, uno de cada cinco se deja en blanco
      if (right || random() > 0.2) a.selected = [options[Math.floor(random() * options.length)].id]
    }
    grade(stored, stampAt(-past.daysAgo))
    state.tests.push(stored)
  }
  for (let ago = 41; ago >= 1; ago--) {
    const minutes = dateAt(-ago).getDay() === 0 ? 0 : 45 + Math.floor(random() * 120)
    if (minutes > 0) state.activity[dayKey(dateAt(-ago))] = { minutes, sessions: 1 + Math.floor(random() * 3) }
  }
  for (const [number, content] of Object.entries(NOTES)) {
    state.notes[topicId(Number(number))] = { content, revision: 1, updated_at: stampAt(-Number(number)) }
  }
  return state
}

// Sobrevive a una recarga de la página, pero no a cerrar la pestaña ni a cambiar de día
function loadState(): State {
  try {
    const saved = JSON.parse(sessionStorage.getItem(DEMO_STATE_KEY) ?? 'null') as State | null
    if (saved?.day === today()) return saved
  } catch { /* sin almacenamiento o estado ilegible: se empieza de nuevo */ }
  return initialState()
}

let state = loadState()

function saveState() {
  try { sessionStorage.setItem(DEMO_STATE_KEY, JSON.stringify(state)) } catch { /* sin almacenamiento */ }
}

// ── Temas y repasos ───────────────────────────────────────────────────────────

const historyOf = (id: number) => state.history[id] ?? []
const reviewedToday = (id: number) => historyOf(id).some((r) => isToday(r.reviewed_at))
const seenBefore = (id: number) => historyOf(id).some((r) => !isToday(r.reviewed_at))

function userTopic(id: number): UserTopic {
  const t = topicData.get(id)!
  const history = historyOf(id)
  const last = history.at(-1) ?? null
  const interval = last?.interval_days ?? 0
  const todayReview = last && isToday(last.reviewed_at) ? last : null
  const next = last ? new Date(new Date(last.reviewed_at.replace(' ', 'T') + 'Z').getTime() + interval * 86_400_000) : null
  return {
    id, user_id: USER_ID, topic_id: id, exam_id: EXAM_ID,
    status: interval >= 21 ? 'mastered' : last ? 'in_progress' : 'not_started',
    importance: null, study_count: history.filter((r) => r.performance_score >= 6).length,
    last_studied_at: last?.reviewed_at ?? null, next_review_at: next ? toStamp(next) : null,
    ease_factor: '2.30', interval_days: interval, created_at: stampAt(-42), updated_at: last?.reviewed_at ?? stampAt(-42),
    title: t.title, description: null, topic_number: t.number, category: blockName(t.block), category_id: t.block, mock_exam_count: 0,
    today_score: todayReview?.performance_score ?? null,
    today_source: todayReview?.source === 'self' || todayReview?.source === 'academia' ? todayReview.source : null,
  }
}

const allTopics = () => [...topicData.keys()].map(userTopic)

// Los repasos del mismo día cuentan como uno: manda el último
function addReview(id: number, score: number, source: string) {
  const before = historyOf(id).filter((r) => !isToday(r.reviewed_at))
  const last = before.at(-1)
  const successes = before.filter((r) => r.performance_score >= 6).length
  let interval = 1
  if (score >= 6 && successes === 1) interval = 6
  if (score >= 6 && successes > 1 && last) {
    const elapsed = daysBetween(stampDay(last.reviewed_at), today())
    const growth = Math.min(2.3, 1.3 + (score - 6) * 0.3)
    interval = elapsed >= last.interval_days
      ? Math.max(last.interval_days + 1, Math.round(last.interval_days * growth))
      : Math.max(last.interval_days, Math.round(Math.max(1, elapsed) * growth))
  }
  state.history[id] = [...before, {
    reviewed_at: toStamp(new Date()), performance_score: score, interval_days: Math.min(60, interval), source,
  }]
}

// ── Tests ─────────────────────────────────────────────────────────────────────

const completedTests = () => state.tests.filter((t) => t.test.status === 'completed')
const topicsOfTest = (t: StoredTest) => [...new Set(t.answers.map((a) => bankById.get(a.question_id)!.topic))]
const findTest = (id: number) => state.tests.find((t) => t.test.id === id) ?? notFound()

// Respuestas corregidas de cada pregunta, en orden
function answersByQuestion(except?: number): Map<number, AnswerResult[]> {
  const map = new Map<number, AnswerResult[]>()
  for (const t of completedTests()) {
    if (t.test.id === except) continue
    for (const a of t.answers) map.set(a.question_id, [...(map.get(a.question_id) ?? []), a.result!])
  }
  return map
}

function failedQuestionIds(): Set<number> {
  return new Set([...answersByQuestion()].filter(([, results]) => results.at(-1) !== 'correct').map(([id]) => id))
}

function detail(stored: StoredTest): TestDetail {
  const completed = stored.test.status === 'completed'
  return {
    test: stored.test,
    questions: stored.answers.map((a, i) => {
      const q = bankById.get(a.question_id)!
      const t = topicData.get(q.topic)!
      return {
        test_attempt_id: stored.test.id, question_id: q.id, position: i + 1, statement: q.statement,
        explanation: completed ? q.explanation : undefined, topic_id: q.topic, category_id: t.block, topic_title: t.title, topic_number: t.number,
        options: q.options.map((o, j) => ({
          id: o.id, question_id: q.id, text: o.text, position: j + 1, ...(completed ? { is_correct: o.correct ? 1 : 0 } : {}),
        })),
        is_multiple: false, selected_option_ids: a.selected, possible_option_ids: a.possible, result: a.result, in_notes: false,
      }
    }),
    ...(completed ? { topic_summary: stored.summary } : {}),
  }
}

function createTest(mode: TestMode, questionIds: number[], minutes: number | null = null): StoredTest {
  if (questionIds.length === 0) throw new ApiError('No hay preguntas con esos filtros', 422, null)
  const stored = newTest(state.nextId++, mode, questionIds, minutes, toStamp(new Date()))
  state.tests.push(stored)
  return stored
}

function matchingQuestions(body: { mode?: TestMode; topic_ids?: number[] }): BankQuestion[] {
  const scope = body.topic_ids ? BANK.filter((q) => body.topic_ids!.includes(q.topic)) : BANK
  if (body.mode !== 'failed' && body.mode !== 'review') return scope
  const failed = failedQuestionIds()
  const due = new Set(body.mode === 'review' ? dueTopics().map((t) => t.topic_id) : [])
  return scope.filter((q) => failed.has(q.id) || due.has(q.topic))
}

function completeTest(stored: StoredTest, answers: { question_id: number; option_ids: number[]; possible_option_ids: number[] }[]) {
  if (stored.test.status === 'completed') return
  for (const a of stored.answers) {
    const given = answers.find((g) => g.question_id === a.question_id)
    a.selected = given?.option_ids ?? []
    a.possible = given?.possible_option_ids ?? []
  }
  grade(stored, toStamp(new Date()))
  stored.summary = topicsOfTest(stored).map((topic) => {
    const own = stored.answers.filter((a) => bankById.get(a.question_id)!.topic === topic)
    const correct = own.filter((a) => a.result === 'correct').length
    const accuracy = correct / own.length
    const applied = own.length >= MIN_QUESTIONS_PER_TOPIC
    const score = accuracy >= 0.9 ? 10 : accuracy >= 0.7 ? 8 : accuracy >= 0.6 ? 6 : accuracy >= 0.4 ? 4 : accuracy >= 0.2 ? 2 : 0
    if (applied) addReview(topic, score, 'test')
    return { topic_id: topic, total: own.length, correct, review_score: applied ? score : null, applied }
  })
}

function topicStats(tests: StoredTest[]): OppyTopicStat[] {
  const map = new Map<number, OppyTopicStat>()
  for (const a of tests.flatMap((t) => t.answers)) {
    const id = bankById.get(a.question_id)!.topic
    const t = topicData.get(id)!
    const stat = map.get(id) ?? {
      topic_id: id, title: t.title, topic_number: t.number, category_name: blockName(t.block), total: 0, correct: 0, wrong: 0, blank: 0, accuracy: 0,
    }
    stat.total++
    stat[a.result!]++
    stat.accuracy = Math.round((stat.correct / stat.total) * 100)
    map.set(id, stat)
  }
  return [...map.values()].sort((a, b) => a.accuracy - b.accuracy)
}

function blockStats(topics: OppyTopicStat[]) {
  return BLOCKS.map((b) => {
    const own = topics.filter((t) => t.category_name === b.name)
    const total = own.reduce((s, t) => s + t.total, 0)
    const correct = own.reduce((s, t) => s + t.correct, 0)
    return { category_id: b.id, category_name: b.name, total, correct, accuracy: total > 0 ? Math.round((correct / total) * 100) : 0 }
  }).filter((b) => b.total > 0)
}

const average = (values: number[]) => values.length === 0 ? null : Math.round((values.reduce((s, v) => s + v, 0) / values.length) * 100) / 100
const scoresOf = (tests: StoredTest[]) => tests.map((t) => Number(t.test.score))

function testStats(): TestStats {
  const tests = completedTests()
  const topics = topicStats(tests)
  const scores = scoresOf(tests)
  const answers = tests.flatMap((t) => t.answers).filter((a) => a.selected.length > 0)
  const doubt = new Map<number, TestStats['by_doubt'][number]>()
  for (const a of answers) {
    const candidates = new Set([...a.selected, ...a.possible])
    const stat = doubt.get(candidates.size) ?? { candidates: candidates.size, total: 0, correct: 0, in_candidates: 0 }
    stat.total++
    if (a.result === 'correct') stat.correct++
    if (bankById.get(a.question_id)!.options.some((o) => o.correct && candidates.has(o.id))) stat.in_candidates++
    doubt.set(candidates.size, stat)
  }
  return {
    summary: { completed: tests.length, last_score: scores.at(-1) ?? null, avg_last5: average(scores.slice(-5)) },
    by_topic: topics.map((t) => ({ topic_id: t.topic_id, topic_title: t.title, topic_number: t.topic_number, total: t.total, correct: t.correct })),
    by_category: blockStats(topics),
    untagged: { total: 0, correct: 0 },
    by_doubt: [...doubt.values()].sort((a, b) => a.candidates - b.candidates),
  }
}

function insights(stored: StoredTest): TestInsights {
  const topics = topicStats([stored]).map((t) => ({ ...t, failed: t.wrong + t.blank })).sort((a, b) => b.failed - a.failed)
  const failing = topics.filter((t) => t.failed > 0)
  const before = answersByQuestion(stored.test.id)
  const score = Number(stored.test.score)
  const previous = average(scoresOf(completedTests().filter((t) => t !== stored)))
  const number = (n: number) => n.toFixed(1).replace('.', ',')
  const tips: string[] = []
  if (failing.length > 0) tips.push(`Donde más has fallado es en el tema ${failing[0].topic_number}: ${failing[0].failed} de ${failing[0].total}.`)
  if (previous !== null) tips.push(score >= previous ? `Vas por encima de tu media, que es ${number(previous)}.` : `Tu media es ${number(previous)}: repasa los fallos y vuelve a intentarlo.`)
  return {
    headline: `${score >= 8 ? '¡Muy bien!' : score >= 5 ? 'Aprobado.' : 'Toca repasar.'} Has sacado un ${number(score)}.`,
    tips,
    suggested_topic_ids: failing.slice(0, 3).map((t) => t.topic_id),
    topics,
    repeated_failures: stored.answers.filter((a) => a.result !== 'correct').flatMap((a) => {
      const seen = before.get(a.question_id) ?? []
      const failed = seen.filter((r) => r !== 'correct').length
      const q = failedQuestion(a.question_id, seen)
      return failed > 0 ? [{ ...q, times_failed_before: failed, times_seen_before: seen.length }] : []
    }).sort((a, b) => b.times_failed_before - a.times_failed_before),
    previous_average: previous,
  }
}

function failedQuestion(id: number, results: AnswerResult[]): OppyFailedQuestion {
  const q = bankById.get(id)!
  const t = topicData.get(q.topic)!
  return {
    question_id: id, statement: q.statement, topic_id: q.topic, topic_title: t.title, topic_number: t.number,
    times_seen: results.length, times_failed: results.filter((r) => r !== 'correct').length, last_result: results.at(-1) ?? null,
  }
}

function oppy(): OppyState {
  const tests = completedTests()
  const topics = topicStats(tests)
  const scores = scoresOf(tests)
  const answered = topics.reduce((s, t) => s + t.total, 0)
  const weakest = topics[0]
  const lastDue = dueTopics()[0]
  return {
    overview: {
      tests_completed: tests.length, average_score: average(scores), recent_average: average(scores.slice(-5)),
      questions_in_bank: BANK.length, accuracy: answered > 0 ? Math.round((topics.reduce((s, t) => s + t.correct, 0) / answered) * 100) : null,
      weak_topics: topics.slice(0, 5), weak_blocks: blockStats(topics).sort((a, b) => a.accuracy - b.accuracy),
      most_failed: [...answersByQuestion()].map(([id, results]) => failedQuestion(id, results))
        .filter((q) => q.times_failed > 0).sort((a, b) => b.times_failed - a.times_failed).slice(0, 5),
      tips: [
        ...(weakest ? [`Tu tema más flojo ahora mismo es T${weakest.topic_number} · ${weakest.title}: aciertas el ${weakest.accuracy}%.`] : []),
        ...(lastDue ? [`Hoy te toca repasar el tema ${lastDue.topic_number}: lo tienes en el repaso mixto.`] : []),
      ],
    },
    notes: [{
      id: 1, author: 'Oppy', title: 'Te damos la bienvenida a la demo', topic_ids: [], test_attempt_id: null,
      body: 'Empieza por el repaso de hoy: al corregirlo verás cómo cambian tus temas y tus próximos repasos.',
      read_at: state.oppyRead ? stampAt(0) : null, created_at: stampAt(0),
    }],
    ai: { configured: false, provider: null, model: null, key_hint: null, default_models: { anthropic: '', openai: '' }, available: false },
    mcp: { url: '', connections: 0 },
  }
}

// ── Sesión de hoy ─────────────────────────────────────────────────────────────

function dueTopics(): UserTopic[] {
  return allTopics()
    .filter((t) => t.next_review_at !== null && stampDay(t.next_review_at) <= today() && !state.todayTopics.includes(t.topic_id))
    .sort((a, b) => a.next_review_at!.localeCompare(b.next_review_at!))
}

function sessionTopic(id: number): SessionTopic {
  const t = userTopic(id)
  const available = questionsOf(id).length
  return {
    topic_id: id, number: t.topic_number, title: t.title, block: t.category,
    days_overdue: t.next_review_at ? Math.max(0, daysBetween(stampDay(t.next_review_at), today())) : 0,
    available_questions: available, self_rated: available < MIN_QUESTIONS_PER_TOPIC,
  }
}

const sameTopics = (a: number[], b: number[]) => a.length === b.length && a.every((id) => b.includes(id))
const testsOfToday = (mode: TestMode) => state.tests.filter((t) => t.test.mode === mode && isToday(t.test.created_at))

// Test de hoy sobre exactamente esos temas: el último hecho o el que está a medias
function testOfToday(topics: number[]): StoredTest | undefined {
  const own = testsOfToday('topics').filter((t) => sameTopics(topicsOfTest(t), topics))
  return own.find((t) => t.test.status === 'completed') ?? own.at(-1)
}

const progressOf = (t: StoredTest | undefined) => t === undefined ? 'pending' as const : t.test.status === 'completed' ? 'done' as const : 'in_progress' as const
const openId = (t: StoredTest | undefined) => t?.test.status === 'in_progress' ? t.test.id : null

// Primero las que se fallaron la última vez
function reviewQuestions(): number[] {
  const failed = failedQuestionIds()
  return dueTopics().flatMap((t) => shuffled(questionsOf(t.topic_id))
    .sort((a, b) => Number(failed.has(b.id)) - Number(failed.has(a.id)))
    .slice(0, QUESTIONS_PER_REVIEW_TOPIC).map((q) => q.id))
}

function dailySession(): DailySession {
  const quiz = state.todayTopics.filter((id) => questionsOf(id).length >= MIN_QUESTIONS_PER_TOPIC)
  const study = (id: number): StudyTopic => {
    const base = sessionTopic(id)
    const test = testOfToday([id])
    return {
      ...base, studied: reviewedToday(id), has_notes: state.notes[id] !== undefined,
      test: base.self_rated || quiz.length < 2 ? null : {
        status: progressOf(test), question_count: base.available_questions, open_test_id: openId(test), minutes: base.available_questions,
      },
    }
  }
  const topics = state.todayTopics.map(study)
  const closingTest = quiz.length > 0 ? testOfToday(quiz) : undefined
  const closing: DailySession['closing'] = quiz.length === 0 ? null : {
    status: progressOf(closingTest), question_count: quiz.length * 5, open_test_id: openId(closingTest), topic_ids: quiz,
  }
  const daily = testsOfToday('daily')
  const open = daily.find((t) => t.test.status === 'in_progress')
  const done = daily.filter((t) => t.test.status === 'completed')
  const questions = open ? open.answers.map((a) => a.question_id) : reviewQuestions()
  const failed = failedQuestionIds()
  const reviewStatus = open ? 'in_progress' : done.length > 0 ? 'done' : questions.length > 0 ? 'pending' : 'none'
  const minutes = todayMinutes()
  const reviewMinutes = reviewStatus === 'none' ? 0 : questions.length
  const testMinutes = topics.reduce((s, t) => s + (t.test?.minutes ?? 0), 0)
  const mistakes = state.tests.filter((t) => t.test.status === 'completed' && isToday(t.test.completed_at)).map((t) => {
    const own = topicsOfTest(t)
    return {
      test_id: t.test.id, mode: t.test.mode, count: Number(t.test.wrong_count) + Number(t.test.blank_count),
      topic_number: own.length === 1 ? topicData.get(own[0])!.number : null,
    }
  }).filter((t) => t.count > 0)

  return {
    date: today(), rest: false, calendar: planDay(0),
    minutes: {
      available: minutes.value, source: minutes.source, review: reviewMinutes, closing: closing?.question_count ?? 0,
      new_topics: Math.max(0, minutes.value - reviewMinutes - testMinutes - (closing?.question_count ?? 0)),
    },
    review: {
      status: reviewStatus, question_count: questions.length, failed_questions: questions.filter((id) => failed.has(id)).length,
      topics: dueTopics().map((t) => ({ ...sessionTopic(t.topic_id), questions: QUESTIONS_PER_REVIEW_TOPIC })),
      deferred: 0, open_test_id: openId(open),
      completed: done.map((t) => ({
        test_id: t.test.id, score: Number(t.test.score), question_count: t.test.question_count, correct: Number(t.test.correct_count),
      })),
    },
    manual_reviews: [],
    new_topics: topics.filter((t) => !seenBefore(t.topic_id)),
    review_topics: [],
    extra_topics: topics.filter((t) => seenBefore(t.topic_id)),
    closing,
    mistakes: { count: mistakes.reduce((s, t) => s + t.count, 0), tests: mistakes },
    done: (reviewStatus === 'done' || reviewStatus === 'none')
      && topics.every((t) => t.studied && (t.test === null || t.test.status === 'done'))
      && (closing === null || closing.status === 'done'),
  }
}

function todayMinutes(): { value: number; source: 'today' | 'weekday' } {
  const own = JSON.parse(state.preferences.study_minutes_today ?? 'null') as { date: string; minutes: number } | null
  if (own?.date === today() && own.minutes > 0) return { value: own.minutes, source: 'today' }
  const weekly = JSON.parse(state.preferences.study_minutes) as Record<string, number>
  return { value: Number(weekly[String(new Date().getDay() || 7)] ?? 0) || 120, source: 'weekday' }
}

// ── Calendario ────────────────────────────────────────────────────────────────

const DAY_LABEL: Record<DayType, string> = {
  nuevo: 'Temas nuevos', repaso: 'Repaso semanal', simulacro_bloque: 'Simulacro de bloque', repaso_bloque: 'Repaso de bloque',
  simulacro_parcial: 'Simulacro parcial', repaso_fallos: 'Repaso de fallos', caso_practico: 'Caso práctico', descanso: 'Descanso',
  festivo: 'Festivo', examen: 'Examen',
}
const FINAL_CYCLE: DayType[] = ['simulacro_parcial', 'repaso_fallos', 'repaso_bloque', 'repaso_fallos']

interface PlannedDay { type: DayType; topics: number[]; block: number | null }

// Reparte los temas pendientes entre los próximos días laborables, con un simulacro al acabar cada bloque
function schedule(): Map<number, PlannedDay> {
  const days = new Map<number, PlannedDay>()
  for (let i = PLAN_START; i <= DAYS_TO_EXAM; i++) {
    const weekday = dateAt(i).getDay()
    days.set(i, { type: weekday === 0 ? 'descanso' : weekday === 6 ? 'repaso' : 'repaso_fallos', topics: [], block: null })
  }
  for (const [id, history] of Object.entries(state.history)) {
    const first = history[0] ? daysBetween(today(), stampDay(history[0].reviewed_at)) : 1
    if (first < 0 && first >= PLAN_START) days.set(first, { type: 'nuevo', topics: [Number(id)], block: null })
  }
  days.set(0, { type: 'nuevo', topics: state.todayTopics, block: null })

  const pending = [...topicData.keys()].filter((id) => historyOf(id).length === 0 && !state.todayTopics.includes(id))
  let studied = 0
  let simulate: number | null = pending.length > 0 ? topicData.get(pending[0])!.block - 1 : null
  let final = 0
  for (let i = 1; i < DAYS_TO_EXAM; i++) {
    const day = days.get(i)!
    if (i >= DAYS_TO_EXAM - 3) {
      days.set(i, { type: i === DAYS_TO_EXAM - 1 ? 'descanso' : 'repaso', topics: [], block: null })
    } else if (day.type !== 'repaso_fallos') {
      continue
    } else if (simulate !== null) {
      days.set(i, { type: 'simulacro_bloque', topics: [], block: simulate })
      simulate = null
    } else if (pending.length > 0) {
      // Un día de cada tres se dedica a los fallos
      if (studied++ % 3 === 2) continue
      const id = pending.shift()!
      const block = topicData.get(id)!.block
      days.set(i, { type: 'nuevo', topics: [id], block: null })
      if (pending.length === 0 || topicData.get(pending[0])!.block !== block) simulate = block
    } else {
      const type = FINAL_CYCLE[final % FINAL_CYCLE.length]
      days.set(i, { type, topics: [], block: type === 'repaso_bloque' ? BLOCKS[Math.floor(final / FINAL_CYCLE.length) % BLOCKS.length].id : null })
      final++
    }
  }
  days.set(DAYS_TO_EXAM, { type: 'examen', topics: [], block: null })
  return days
}

function dayTestQuestions(day: PlannedDay): number[] {
  if (day.type === 'descanso' || day.type === 'examen' || day.type === 'nuevo') return []
  if (day.type === 'repaso_fallos') return [...failedQuestionIds()].slice(0, 20)
  const scope = day.block === null ? BANK.filter((q) => historyOf(q.topic).length > 0) : BANK.filter((q) => topicData.get(q.topic)!.block === day.block)
  return shuffled(scope).slice(0, 20).map((q) => q.id)
}

function buildDay(offset: number, day: PlannedDay): PlanDay {
  const date = dayKey(dateAt(offset))
  const own = state.days[date]
  const linked = state.tests.find((t) => t.test.mode === 'review' && stampDay(t.test.created_at) === date)
  const questions = offset < 0 ? [] : dayTestQuestions(day)
  const autoDone = offset < 0 || (offset === 0 && day.topics.length > 0 && day.topics.every(reviewedToday))
  const rest = day.type === 'descanso' || day.type === 'examen'
  const status = day.type === 'examen' ? 'exam' : rest ? 'rest' : own?.status ?? (autoDone ? 'done' : offset === 0 ? 'pending' : 'upcoming')
  const label = day.type === 'nuevo' && day.topics.length === 1 ? 'Tema nuevo' : DAY_LABEL[day.type]
  const blocks = day.block === null ? [] : [{ block_id: day.block, name: blockName(day.block) }]
  const test = questions.length === 0 ? null : {
    params: { mode: 'review', question_count: questions.length, topic_ids: [], block_ids: [] },
    test_attempt_id: openId(linked), test_url: null,
  }
  const phase = offset >= DAYS_TO_EXAM - 3 ? 'taper' : offset > 0 && day.topics.length === 0 && offset > lastNewTopicDay() ? 'consolidacion' : 'temario'
  return {
    date, weekday: dateAt(offset).toLocaleDateString('es-ES', { weekday: 'long' }), type: day.type, types: [day.type],
    label, phase, is_today: offset === 0, is_locked: false,
    status,
    status_source: own?.status ? 'manual' : 'auto', holiday: null,
    topics: day.topics.map((id) => {
      const t = topicData.get(id)!
      return {
        topic_id: id, number: t.number, title: t.title, block_id: t.block, block: blockName(t.block),
        role: offset === 0 && seenBefore(id) ? 'repaso' : 'nuevo', studied: offset < 0 || (offset === 0 && reviewedToday(id)),
      }
    }),
    blocks,
    activities: rest ? [] : [{ type: day.type, label, blocks, question_count: questions.length || null, done: status === 'done' || status === 'skipped', test }],
    question_count: questions.length || null, checklist: [], test,
    note: own?.note ?? null, app_url: '',
  }
}

const planDay = (offset: number) => buildDay(offset, schedule().get(offset)!)
const lastNewTopicDay = () => Math.max(...[...schedule()].filter(([, d]) => d.type === 'nuevo').map(([i]) => i))

function offsetOf(date: string): number {
  const offset = daysBetween(today(), date)
  return offset >= PLAN_START && offset <= DAYS_TO_EXAM ? offset : notFound()
}

function studyPlan(): StudyPlan {
  const topics = allTopics()
  const covered = topics.filter((t) => t.status !== 'not_started').length
  const blocks = blockStats(topicStats(completedTests()))
  const studyDays = [...schedule()].filter(([, d]) => d.type !== 'descanso' && d.type !== 'examen')
  const pastDays = studyDays.filter(([i]) => i < 0).length
  // Temas vistos por primera vez en las últimas 4 semanas
  const recent = Object.values(state.history).filter((h) => h[0] && daysBetween(stampDay(h[0].reviewed_at), today()) <= 28).length
  return {
    id: 1, start_date: dayKey(dateAt(PLAN_START)), exam_date: exam().exam_date, exam: targetExam(),
    settings: {
      weekly_pattern: { 1: 'nuevo', 2: 'nuevo', 3: 'nuevo', 4: 'nuevo', 5: 'nuevo', 6: 'repaso', 7: 'descanso' },
      taper_days: 3, sim_min: 10, sim_max: 20, national_holidays: false, case_practice_per_week: 0, start_from_scratch: false, consolidation_share: 30,
    },
    last_regenerated_at: null, last_reason: null, exceptions: [], warnings: [],
    paces: BLOCKS.map((b) => {
      const own = topics.filter((t) => t.category_id === b.id)
      const accuracy = blocks.find((s) => s.category_id === b.id)?.accuracy ?? null
      return {
        block_id: b.id, block: b.name, comfort: 'auto', effective_comfort: 'normal', topics_per_day: 1, manual_pace: null,
        source: accuracy === null ? 'auto' : 'tests', accuracy, pending: own.filter((t) => t.status === 'not_started').length, total: own.length, adjusted: false,
      }
    }),
    summary: {
      topics_total: topics.length, topics_covered: covered, topics_pending: topics.length - covered, topics_unscheduled: 0,
      expected_by_today: covered, covered_by_today: covered, delta: 0,
      study_days_total: studyDays.length, study_days_past: pastDays, study_days_done: pastDays,
      temario_end_date: dayKey(dateAt(lastNewTopicDay())), days_to_exam: DAYS_TO_EXAM,
    },
    pace: { status: 'ok', planned: recent, studied: recent, compliance: 100, projected_end_date: dayKey(dateAt(lastNewTopicDay())), topics_left_at_exam: 0 },
  }
}

// ── Proceso, apuntes y banco ──────────────────────────────────────────────────

function exam(): Exam {
  return {
    id: EXAM_ID, process_id: 1, name: 'Ejercicio único', type: 'test', position: 1, is_eliminatory: true, description: null,
    exam_date: dayKey(dateAt(DAYS_TO_EXAM)), topics_per_draw: null, topics_to_develop: null, test_question_count: 60, test_options_count: 4,
    test_penalty: PENALTY, test_duration_minutes: 70, test_block_distribution: null, config: null, status: 'pending', result_score: null,
    includes: [], own_topic_count: TOPICS.length, effective_topic_ids: [...topicData.keys()], practice_count: 0, practice_minutes: 0,
    is_active: 1, created_at: stampAt(-42), updated_at: stampAt(-42),
  }
}

const targetExam = () => ({ exam_id: EXAM_ID, name: DEMO_PROCESS, exam_date: dayKey(dateAt(DAYS_TO_EXAM)), test_question_count: 60 })

function plainText(node: NoteNode | NoteDoc | null): string {
  if (!node) return ''
  return ('text' in node && node.text) || (node.content ?? []).map(plainText).filter(Boolean).join(' ')
}

const wordCount = (content: NoteDoc | null) => plainText(content).split(/\s+/).filter(Boolean).length

function noteMeta(id: number) {
  const note = state.notes[id]
  return { topic_id: id, revision: note?.revision ?? 0, word_count: wordCount(note?.content ?? null), updated_at: note?.updated_at ?? null }
}

const noteList = () => Object.entries(state.notes)
  .map(([id, n]) => ({ topic_id: Number(id), word_count: wordCount(n.content), updated_at: n.updated_at, preview: plainText(n.content).slice(0, 160) }))
  .sort((a, b) => b.updated_at.localeCompare(a.updated_at))

function bankQuestion(q: BankQuestion, answers: Map<number, AnswerResult[]>): Question {
  const t = topicData.get(q.topic)!
  const results = answers.get(q.id) ?? []
  return {
    id: q.id, user_id: USER_ID, exam_id: EXAM_ID, statement: q.statement, explanation: q.explanation, topic_id: q.topic, category_id: null,
    created_at: stampAt(-42), updated_at: stampAt(-42), topic_title: t.title, topic_number: t.number, category_name: blockName(t.block),
    times_answered: results.length, times_correct: results.filter((r) => r === 'correct').length,
    options: q.options.map((o, i) => ({ id: o.id, question_id: q.id, text: o.text, position: i + 1, is_correct: o.correct ? 1 : 0 })),
  }
}

const normalize = (s: string) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()

function questionPage(query: URLSearchParams) {
  const [kind, id] = (query.get('filter') ?? '').split(':')
  const search = normalize(query.get('search') ?? '')
  const page = Number(query.get('page') ?? 1)
  const size = Number(query.get('per_page') ?? 50)
  const found = BANK.filter((q) => (kind !== 'topic' || q.topic === Number(id)) && kind !== 'untagged'
    && (kind !== 'block' || topicData.get(q.topic)!.block === Number(id)) && normalize(q.statement).includes(search))
  const answers = answersByQuestion()
  return {
    questions: found.slice((page - 1) * size, page * size).map((q) => bankQuestion(q, answers)),
    total: found.length, page, has_more: found.length > page * size,
  }
}

function testPage(query: URLSearchParams) {
  const page = Number(query.get('page') ?? 1)
  const size = Number(query.get('per_page') ?? 20)
  const tests = state.tests.map((t) => t.test).reverse()
  return { tests: tests.slice((page - 1) * size, page * size), total: tests.length, page, has_more: tests.length > page * size, stats: page === 1 ? testStats() : null }
}

// ── Rutas ─────────────────────────────────────────────────────────────────────

function notFound(): never {
  throw new ApiError('No encontrado', 404, null)
}

// eslint-disable-next-line @typescript-eslint/no-explicit-any -- cuerpos JSON de rutas distintas
type Handler = (ctx: { id: string; query: URLSearchParams; body: any }) => unknown

const user: User = {
  id: USER_ID, email: DEMO_EMAIL, role_id: 0, role_name: 'user', oposicion_id: 1, provider: 'google', provider_id: null, created_at: stampAt(-42),
}

// «*» es un tramo variable de la ruta (id)
const ROUTES: Record<string, Handler | undefined> = {
  'GET /me': () => ({ user, access: { has_access: true, source: 'vip', trial_ends_at: null, subscription: null } }),

  'GET /topics': () => ({ topics: allTopics(), total: TOPICS.length }),
  'GET /topic-categories': () => ({ categories: BLOCKS.map((b) => ({ ...b, created_at: stampAt(-42), updated_at: stampAt(-42) })), total: BLOCKS.length }),
  'GET /exams': () => ({
    process: {
      id: 1, user_id: USER_ID, oposicion_id: 1, name: DEMO_PROCESS, is_active: 1, finished_at: null, created_at: stampAt(-42), updated_at: stampAt(-42),
    },
    exams: [exam()], total: 1,
  }),
  'GET /oposiciones': () => ({ oposiciones: [] }),
  'GET /oposiciones/search': () => ({ oposiciones: [] }),
  'GET /mock-exams': () => ({ mock_exams: [], total: 0 }),
  'GET /practice': () => ({ sessions: [], stats: { count: 0, minutes: 0, minutes_week: 0, minutes_by_skill: {}, avg_score: null } }),
  'GET /faqs': () => ({ faqs: FAQS.map((f, i) => ({ id: i + 1, display_order: i + 1, ...f })) }),
  'GET /mcp/connections': () => ({ url: '', connections: [] }),

  'GET /preferences': () => ({ preferences: state.preferences }),
  'PUT /preferences/*': ({ id, body }) => {
    state.preferences[id] = String(body.value)
    return { key: id, value: state.preferences[id] }
  },

  'GET /oppy': oppy,
  'POST /oppy/notes/read': () => { state.oppyRead = true },

  'GET /topic-reviews/history': () => ({ history: state.history }),
  'GET /topic-reviews/today': () => ({
    reviews: Object.fromEntries(allTopics().filter((t) => t.today_score !== null).map((t) => [t.topic_id, t.today_score])),
  }),
  'POST /topic-reviews': ({ body }) => {
    const id = Number(body.topic_id)
    if (!topicData.has(id)) notFound()
    addReview(id, Number(body.performance_score), body.source ?? 'self')
    if (body.session_id) endSession(Number(body.session_id))
    return { review: historyOf(id).at(-1), user_topic: userTopic(id) }
  },

  'GET /study-sessions/activity': () => ({ days: Object.entries(state.activity).map(([date, d]) => ({ date, ...d })) }),
  'POST /study-sessions': ({ body }) => {
    const id = state.nextId++
    state.running[id] = { started_at: toStamp(new Date()), topic_id: body.topic_id ?? null }
    return { session: { id, user_id: USER_ID, ...state.running[id], pomodoro_enabled: body.pomodoro_enabled ? 1 : 0, ended_at: null, duration_minutes: null } }
  },
  'POST /study-sessions/*/end': ({ id }) => ({ session: endSession(Number(id)) }),

  'GET /daily-session': dailySession,
  'PUT /daily-session/topics': ({ body }) => {
    const studied = state.todayTopics.filter(reviewedToday)
    state.todayTopics = [...new Set([...studied, ...(body.topic_ids as number[]).map(Number)])].filter((id) => topicData.has(id))
    return dailySession()
  },
  'POST /daily-session/review-test': () => {
    const open = testsOfToday('daily').find((t) => t.test.status === 'in_progress')
    return { test_id: (open ?? createTest('daily', shuffled(reviewQuestions()))).test.id }
  },
  'POST /daily-session/topic-test': ({ body }) => ({ test_id: sessionTest([Number(body.topic_id)]) }),
  'POST /daily-session/free-test': ({ body }) => {
    const topics = (body.topic_ids as number[]).map(Number)
    const perTopic = topics.length === 1 ? 20 : Math.min(10, Math.ceil(30 / topics.length))
    const ids = topics.flatMap((id) => shuffled(questionsOf(id)).slice(0, perTopic).map((q) => q.id))
    return { test_id: createTest('topics', shuffled(ids).slice(0, 30)).test.id }
  },
  'POST /daily-session/closing-test': () => ({ test_id: sessionTest(dailySession().closing?.topic_ids ?? []) }),

  'GET /tests': ({ query }) => testPage(query),
  'POST /tests': ({ body }) => {
    const ids = shuffled(matchingQuestions(body)).slice(0, Number(body.question_count)).map((q) => q.id)
    const minutes = body.duration_minutes && body.proportional_duration
      ? Math.max(1, Math.round((ids.length * Number(exam().test_duration_minutes)) / Number(exam().test_question_count)))
      : body.duration_minutes ?? null
    return detail(createTest(body.mode, ids, minutes))
  },
  'POST /tests/available': ({ body }) => ({ available: matchingQuestions(body).length }),
  'GET /tests/*': ({ id }) => detail(findTest(Number(id))),
  'GET /tests/*/insights': ({ id }) => insights(findTest(Number(id))),
  'POST /tests/*/complete': ({ id, body }) => {
    const stored = findTest(Number(id))
    completeTest(stored, body.answers)
    return detail(stored)
  },
  'DELETE /tests/*': ({ id }) => { state.tests = state.tests.filter((t) => t.test.id !== Number(id)) },

  'GET /questions': ({ query }) => questionPage(query),
  'GET /questions/summary': () => ({
    questions: BANK.map((q) => ({ id: q.id, exam_id: EXAM_ID, topic_id: q.topic, category_id: null, category_name: blockName(topicData.get(q.topic)!.block) })),
    total: BANK.length,
  }),

  'GET /annexes': () => ({ annexes: [] }),
  'GET /notes': () => ({ notes: noteList() }),
  'GET /notes/search': ({ query }) => {
    const search = normalize(query.get('q') ?? '')
    return {
      results: Object.entries(state.notes).flatMap(([id, n]) => {
        const body = plainText(n.content)
        const at = normalize(body).indexOf(search)
        return at < 0 ? [] : [{ kind: 'topic', id: Number(id), topic_id: Number(id), snippet: body.slice(Math.max(0, at - 40), at + 100), updated_at: n.updated_at }]
      }),
    }
  },
  'GET /notes/topics/*': ({ id }) => ({ note: { content: state.notes[Number(id)]?.content ?? null, ...noteMeta(Number(id)) } }),
  'PUT /notes/topics/*': ({ id, body }) => {
    const topic = Number(id)
    if (!topicData.has(topic)) notFound()
    state.notes[topic] = { content: body.content, revision: (state.notes[topic]?.revision ?? 0) + 1, updated_at: toStamp(new Date()) }
    return { note: noteMeta(topic) }
  },

  'GET /study-plan': () => ({ today: today(), target_exam: targetExam(), plan: studyPlan() }),
  'GET /study-plan/calendar': ({ query }) => {
    const [from, to] = [query.get('from') ?? '', query.get('to') ?? '']
    return {
      today: today(), plan: studyPlan(),
      days: [...schedule()].filter(([i]) => dayKey(dateAt(i)) >= from && dayKey(dateAt(i)) <= to)
        .sort(([a], [b]) => a - b).map(([i, d]) => buildDay(i, d)),
    }
  },
  'GET /study-plan/days/*': ({ id }) => planDay(offsetOf(id)),
  'PUT /study-plan/days/*': ({ id, body }) => {
    const offset = offsetOf(id)
    const keys = Object.keys(body)
    if (!keys.every((k) => k === 'note' || k === 'status')) blocked()
    const { status, ...saved } = state.days[id] ?? {}
    const next = body.status ?? status
    state.days[id] = { ...saved, ...('note' in body ? { note: body.note } : {}), ...(next === 'done' || next === 'skipped' ? { status: next } : {}) }
    return planDay(offset)
  },
  'POST /study-plan/days/*/test': ({ id }) => ({
    test_id: createTest('review', dayTestQuestions(schedule().get(offsetOf(id))!)).test.id, app_url: '',
  }),
}

function sessionTest(topics: number[]): number {
  const known = testOfToday(topics)
  if (known?.test.status === 'in_progress') return known.test.id
  return createTest('topics', shuffled(BANK.filter((q) => topics.includes(q.topic))).map((q) => q.id)).test.id
}

function endSession(id: number) {
  const session = state.running[id]
  if (!session) return notFound()
  const minutes = Math.round((Date.now() - Date.parse(session.started_at.replace(' ', 'T') + 'Z')) / 60_000)
  const day = state.activity[today()] ?? { minutes: 0, sessions: 0 }
  state.activity[today()] = { minutes: day.minutes + minutes, sessions: day.sessions + 1 }
  delete state.running[id]
  return { id, user_id: USER_ID, ...session, ended_at: toStamp(new Date()), duration_minutes: minutes }
}

function blocked(): never {
  window.dispatchEvent(new CustomEvent(DEMO_BLOCKED_EVENT))
  throw new ApiError(BLOCKED_MESSAGE, 403, null)
}

function findRoute(method: string, path: string): { handler: Handler; id: string } | null {
  const exact = ROUTES[`${method} ${path}`]
  if (exact) return { handler: exact, id: '' }
  const parts = path.split('/')
  for (let i = parts.length - 1; i > 0; i--) {
    const handler = ROUTES[`${method} ${parts.map((part, j) => (j === i ? '*' : part)).join('/')}`]
    if (handler) return { handler, id: decodeURIComponent(parts[i]) }
  }
  return null
}

export async function demoFetch(path: string, options: RequestInit = {}): Promise<unknown> {
  const method = (options.method ?? 'GET').toUpperCase()
  const url = new URL(path, 'https://demo.invalid')
  const route = findRoute(method, url.pathname)
  if (!route) return method === 'GET' ? notFound() : blocked()
  // Con la pestaña abierta de un día para otro, se empieza de nuevo
  if (state.day !== today()) state = initialState()
  const body = typeof options.body === 'string' ? JSON.parse(options.body) : {}
  const result = route.handler({ id: route.id, query: url.searchParams, body })
  if (method !== 'GET') saveState()
  // Copia: quien lo recibe no comparte objetos con el estado de la demo
  return result === undefined ? null : structuredClone(result)
}
