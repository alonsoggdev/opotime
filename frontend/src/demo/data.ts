import type { NoteDoc, NoteNode } from '../types'

// Contenido fijo de la demo: una convocatoria inventada con su temario, preguntas, apuntes e historial.
// Las fechas van en días respecto a hoy para que la demo siempre parezca recién usada.

export const DEMO_PROCESS = 'Auxiliar Administrativo (convocatoria de ejemplo)'
export const DEMO_EMAIL = 'demo@ejemplo.com'
export const DAYS_TO_EXAM = 60
export const PLAN_START = -14

export const BLOCKS = [
  { id: 1, name: 'Organización del Estado' },
  { id: 2, name: 'Derecho administrativo' },
  { id: 3, name: 'Empleo público y transparencia' },
  { id: 4, name: 'Ofimática' },
]

// Pregunta: enunciado, explicación y respuestas, con la correcta la primera (se barajan al cargar)
type DemoQuestion = [statement: string, explanation: string, correct: string, ...wrong: string[]]
// Repaso pasado: [hace cuántos días, nota, días hasta el siguiente]
type DemoReview = [daysAgo: number, score: number, interval: number]

export interface DemoTopic {
  number: number
  block: number
  title: string
  reviews?: DemoReview[]
  // Probabilidad de acierto con la que se genera su historial de tests
  skill?: number
  questions?: DemoQuestion[]
}

export const TOPICS: DemoTopic[] = [
  {
    number: 1, block: 1, title: 'La Constitución Española de 1978: estructura y contenido', skill: 0.95,
    reviews: [[40, 8, 1], [39, 10, 6], [33, 10, 15], [18, 10, 38]],
    questions: [
      ['¿En qué fecha se aprobó la Constitución en referéndum?', 'El referéndum fue el 6 de diciembre de 1978. El 27 la sancionó el Rey y el 29 se publicó en el BOE.', '6 de diciembre de 1978', '31 de octubre de 1978', '27 de diciembre de 1978', '29 de diciembre de 1978'],
      ['¿Cuántos artículos tiene la Constitución?', 'Tiene 169 artículos, repartidos en un título preliminar y diez títulos numerados.', '169', '155', '168', '180'],
      ['Según el artículo 1.1, España se constituye en un Estado…', 'Artículo 1.1 de la Constitución.', 'Social y democrático de Derecho', 'Federal y democrático de Derecho', 'Liberal y parlamentario', 'Social y autonómico'],
      ['¿En quién reside la soberanía nacional?', 'Artículo 1.2: la soberanía nacional reside en el pueblo español, del que emanan los poderes del Estado.', 'En el pueblo español', 'En las Cortes Generales', 'En la Corona', 'En el Gobierno'],
      ['¿Cuál es la forma política del Estado español?', 'Artículo 1.3 de la Constitución.', 'La Monarquía parlamentaria', 'La Monarquía constitucional', 'La República parlamentaria', 'El Estado de las autonomías'],
    ],
  },
  {
    number: 2, block: 1, title: 'Derechos fundamentales y libertades públicas', skill: 0.8,
    reviews: [[37, 6, 1], [36, 8, 6], [30, 8, 12], [18, 8, 23]],
    questions: [
      ['¿Cuál es el plazo máximo de la detención preventiva?', 'Artículo 17.2: en el plazo máximo de 72 horas el detenido debe quedar en libertad o a disposición judicial.', '72 horas', '24 horas', '48 horas', '96 horas'],
      ['El derecho de reunión pacífica y sin armas…', 'Artículo 21.1. Si es en lugares de tránsito público, solo hay que comunicarla antes a la autoridad.', 'No necesita autorización previa', 'Necesita autorización del alcalde', 'Necesita autorización judicial', 'Solo se reconoce a los partidos políticos'],
      ['¿Qué ley desarrolla los derechos fundamentales y las libertades públicas?', 'Artículo 81.1 de la Constitución.', 'Una ley orgánica', 'Una ley ordinaria', 'Un decreto legislativo', 'Un decreto-ley'],
      ['¿Qué artículo de la Constitución reconoce el derecho a la educación?', 'Artículo 27. El 24 es la tutela judicial efectiva y el 35, el deber de trabajar y el derecho al trabajo.', 'El artículo 27', 'El artículo 20', 'El artículo 24', 'El artículo 35'],
      ['¿Qué derecho puede protegerse con el recurso de amparo ante el Tribunal Constitucional?', 'Artículo 53.2: protege los artículos 14 a 29 y la objeción de conciencia del 30.', 'La libertad de expresión', 'El derecho a una vivienda digna', 'El derecho a la propiedad privada', 'La protección de la salud'],
    ],
  },
  {
    number: 3, block: 1, title: 'La Corona: funciones y refrendo', skill: 0.88,
    reviews: [[33, 8, 1], [32, 10, 6], [26, 10, 15], [11, 8, 28]],
    questions: [
      ['Según la Constitución, la persona del Rey es…', 'Artículo 56.3. Por eso sus actos necesitan refrendo.', 'Inviolable y no está sujeta a responsabilidad', 'Inviolable, pero responde ante las Cortes', 'Responsable ante el Tribunal Supremo', 'Responsable solo por delitos graves'],
      ['¿Quién refrenda, con carácter general, los actos del Rey?', 'Artículo 64.1: el Presidente del Gobierno y, en su caso, los Ministros competentes.', 'El Presidente del Gobierno y, en su caso, los Ministros competentes', 'El Presidente del Senado', 'El Consejo de Estado', 'El Tribunal Constitucional'],
      ['¿Quién acredita a los embajadores?', 'Artículo 63.1 de la Constitución.', 'El Rey', 'El Ministro de Asuntos Exteriores', 'El Presidente del Gobierno', 'Las Cortes Generales'],
      ['Si las Cortes Generales nombran la Regencia, ¿cuántas personas la componen?', 'Artículo 59.3: una, tres o cinco personas.', 'Una, tres o cinco', 'Siempre una', 'Dos o cuatro', 'Siempre siete'],
      ['¿A quién corresponde el mando supremo de las Fuerzas Armadas?', 'Artículo 62 h) de la Constitución.', 'Al Rey', 'Al Ministro de Defensa', 'Al Presidente del Gobierno', 'Al Jefe del Estado Mayor de la Defensa'],
    ],
  },
  {
    number: 4, block: 1, title: 'Las Cortes Generales: Congreso y Senado', skill: 0.35,
    reviews: [[29, 4, 1], [28, 6, 1], [27, 6, 6], [21, 6, 8], [13, 4, 1], [12, 6, 10]],
    questions: [
      ['¿Entre qué número de diputados fija la Constitución la composición del Congreso?', 'Artículo 68.1: mínimo 300 y máximo 400. Los 350 actuales los fija la ley electoral.', 'Entre 300 y 400', 'Entre 250 y 350', 'Entre 350 y 400', 'Son exactamente 350'],
      ['¿Cuántos senadores se eligen, con carácter general, en cada provincia?', 'Artículo 69.2: cuatro senadores por provincia.', 'Cuatro', 'Dos', 'Tres', 'Cinco'],
      ['¿Cuáles son los periodos ordinarios de sesiones de las Cámaras?', 'Artículo 73.1 de la Constitución.', 'De septiembre a diciembre y de febrero a junio', 'De enero a junio y de septiembre a diciembre', 'De octubre a diciembre y de marzo a julio', 'De septiembre a junio, sin interrupción'],
      ['¿Cuántos miembros, como mínimo, tiene la Diputación Permanente de cada Cámara?', 'Artículo 78.1: un mínimo de veintiún miembros.', '21', '15', '25', '31'],
      ['¿De qué plazo dispone el Senado para vetar o enmendar un proyecto de ley ordinaria?', 'Artículo 90.2: dos meses desde que recibe el texto; veinte días naturales si es urgente.', 'Dos meses', 'Un mes', 'Tres meses', 'Quince días'],
    ],
  },
  {
    number: 5, block: 1, title: 'El Gobierno y su relación con las Cortes', skill: 0.65,
    reviews: [[22, 8, 1], [21, 8, 6], [15, 8, 14]],
    questions: [
      ['¿Quién propone al candidato a la Presidencia del Gobierno?', 'Artículo 99.1: el Rey, a través del Presidente del Congreso.', 'El Rey, a través del Presidente del Congreso', 'El Presidente del Senado', 'El partido más votado', 'La Mesa del Congreso'],
      ['¿Quién debe proponer, como mínimo, una moción de censura?', 'Artículo 113.2, y debe incluir un candidato a la Presidencia del Gobierno.', 'La décima parte de los diputados', 'La quinta parte de los diputados', 'Dos grupos parlamentarios', '50 diputados o 50 senadores'],
      ['¿Quién nombra a los ministros?', 'Artículo 100 de la Constitución.', 'El Rey, a propuesta del Presidente del Gobierno', 'El Presidente del Gobierno, sin intervención del Rey', 'El Congreso de los Diputados', 'El Consejo de Ministros'],
      ['¿Qué mayoría del Congreso hace falta para otorgar la cuestión de confianza?', 'Artículo 112: basta la mayoría simple de los diputados.', 'Mayoría simple', 'Mayoría absoluta', 'Tres quintos', 'Dos tercios'],
      ['Si ningún candidato logra la investidura, ¿en qué plazo desde la primera votación se disuelven las Cámaras?', 'Artículo 99.5: dos meses desde la primera votación de investidura.', 'Dos meses', 'Un mes', 'Tres meses', 'Cuarenta y ocho horas'],
    ],
  },
  {
    number: 6, block: 2, title: 'El acto administrativo: requisitos, validez y eficacia', skill: 0.7,
    reviews: [[14, 6, 1], [13, 8, 6], [7, 8, 7]],
    questions: [
      ['¿Desde cuándo producen efectos, con carácter general, los actos administrativos?', 'Artículo 39.1 de la Ley 39/2015, salvo que en ellos se disponga otra cosa.', 'Desde la fecha en que se dictan', 'Desde su publicación en el BOE', 'A los veinte días de dictarse', 'Desde que son firmes'],
      ['¿En qué plazo debe cursarse la notificación de un acto?', 'Artículo 40.2 de la Ley 39/2015: diez días desde la fecha en que se dictó.', 'Diez días', 'Cinco días', 'Quince días', 'Un mes'],
      ['Un acto dictado por órgano manifiestamente incompetente por razón de la materia es…', 'Artículo 47.1 b) de la Ley 39/2015.', 'Nulo de pleno derecho', 'Anulable', 'Válido, pero ineficaz', 'Una irregularidad no invalidante'],
      ['Los actos que incurren en desviación de poder son…', 'Artículo 48.1 de la Ley 39/2015: cualquier infracción del ordenamiento, incluso la desviación de poder.', 'Anulables', 'Nulos de pleno derecho', 'Inexistentes', 'Siempre válidos'],
      ['¿Qué actos deben motivarse?', 'Artículo 35.1 a) de la Ley 39/2015.', 'Los que limitan derechos subjetivos o intereses legítimos', 'Todos, sin excepción', 'Solo los favorables', 'Solo los reglamentos'],
    ],
  },
  {
    number: 7, block: 2, title: 'El procedimiento administrativo común', skill: 0.6,
    reviews: [[6, 8, 1], [5, 8, 6]],
    questions: [
      ['Si no se dice otra cosa, los plazos señalados por días se entienden…', 'Artículo 30.2 de la Ley 39/2015: hábiles, sin contar sábados, domingos ni festivos.', 'Hábiles', 'Naturales', 'Lectivos', 'Hábiles, incluidos los sábados'],
      ['¿Qué plazo se da para subsanar una solicitud incompleta?', 'Artículo 68.1 de la Ley 39/2015.', 'Diez días', 'Cinco días', 'Quince días', 'Veinte días'],
      ['¿Cuánto dura el trámite de audiencia?', 'Artículo 82.2 de la Ley 39/2015.', 'Entre diez y quince días', 'Entre cinco y diez días', 'Veinte días', 'Un mes'],
      ['¿Cuál es el plazo mínimo de la información pública?', 'Artículo 83.2 de la Ley 39/2015.', 'Veinte días', 'Diez días', 'Quince días', 'Treinta días'],
      ['Si el interesado paraliza el procedimiento que inició, ¿cuándo se produce la caducidad?', 'Artículo 95.1 de la Ley 39/2015, previa advertencia de la Administración.', 'A los tres meses', 'Al mes', 'A los seis meses', 'Al año'],
    ],
  },
  {
    number: 8, block: 2, title: 'Los recursos administrativos',
    questions: [
      ['¿Qué plazo hay para el recurso de alzada contra un acto expreso?', 'Artículo 122.1 de la Ley 39/2015.', 'Un mes', 'Quince días', 'Dos meses', 'Tres meses'],
      ['¿Cuál es el plazo máximo para resolver el recurso de alzada?', 'Artículo 122.2 de la Ley 39/2015.', 'Tres meses', 'Un mes', 'Dos meses', 'Seis meses'],
      ['¿Cuál es el plazo máximo para resolver el recurso de reposición?', 'Artículo 124.2 de la Ley 39/2015.', 'Un mes', 'Quince días', 'Dos meses', 'Tres meses'],
      ['El recurso potestativo de reposición se interpone ante…', 'Artículo 123.1 de la Ley 39/2015.', 'El mismo órgano que dictó el acto', 'El superior jerárquico', 'El juzgado de lo contencioso-administrativo', 'El Consejo de Estado'],
      ['¿Qué plazo hay para el recurso extraordinario de revisión por error de hecho?', 'Artículo 125.2 de la Ley 39/2015: cuatro años desde la notificación. En los demás casos, tres meses.', 'Cuatro años', 'Un año', 'Tres meses', 'Cinco años'],
    ],
  },
  {
    number: 9, block: 2, title: 'La obligación de resolver y el silencio administrativo',
    questions: [
      ['Si la norma no fija plazo máximo para resolver y notificar, ¿cuál se aplica?', 'Artículo 21.3 de la Ley 39/2015.', 'Tres meses', 'Un mes', 'Seis meses', 'Dos meses'],
      ['¿Qué plazo máximo para resolver no puede superar un reglamento?', 'Artículo 21.2 de la Ley 39/2015, salvo que lo amplíe una ley o el Derecho de la Unión Europea.', 'Seis meses', 'Tres meses', 'Nueve meses', 'Un año'],
      ['En los procedimientos iniciados por el interesado, el silencio es, por regla general…', 'Artículo 24.1 de la Ley 39/2015.', 'Estimatorio', 'Desestimatorio', 'Causa de caducidad', 'Causa de nulidad'],
      ['En el ejercicio del derecho de petición, el silencio es…', 'Artículo 24.1 de la Ley 39/2015: es una de las excepciones a la regla general.', 'Desestimatorio', 'Estimatorio', 'Causa de caducidad', 'Causa de archivo'],
      ['¿En qué plazo se expide de oficio el certificado del silencio producido?', 'Artículo 24.4 de la Ley 39/2015.', 'Quince días', 'Cinco días', 'Diez días', 'Un mes'],
    ],
  },
  {
    number: 10, block: 3, title: 'El personal al servicio de las Administraciones Públicas',
    questions: [
      ['¿Qué funciones realiza el personal eventual?', 'Artículo 12.1 del Estatuto Básico del Empleado Público.', 'De confianza o asesoramiento especial', 'Las propias de los funcionarios de carrera', 'De sustitución por vacaciones', 'De inspección'],
      ['¿Qué edad mínima se exige para acceder al empleo público?', 'Artículo 56.1 c) del Estatuto Básico del Empleado Público.', '16 años', '18 años', '21 años', '14 años'],
      ['¿En qué subgrupos se divide el grupo A?', 'Artículo 76 del Estatuto Básico del Empleado Público.', 'A1 y A2', 'A1, A2 y A3', 'A, B y C', 'No se divide'],
      ['¿Qué título se exige para el subgrupo C2?', 'Artículo 76 del Estatuto Básico del Empleado Público.', 'Graduado en ESO', 'Bachiller', 'Técnico Superior', 'Grado universitario'],
      ['¿Cuál de estos NO es un tipo de empleado público?', 'Artículo 8.2 del Estatuto Básico: funcionarios de carrera e interinos, laborales y eventuales.', 'El personal voluntario', 'El funcionario interino', 'El personal laboral', 'El personal eventual'],
    ],
  },
  {
    number: 11, block: 3, title: 'Derechos, deberes y régimen disciplinario',
    questions: [
      ['¿Cómo se clasifican las faltas disciplinarias?', 'Artículo 95.1 del Estatuto Básico del Empleado Público.', 'Muy graves, graves y leves', 'Graves y leves', 'Muy graves y graves', 'Dolosas e imprudentes'],
      ['¿A los cuántos años prescriben las faltas muy graves?', 'Artículo 97.1 del Estatuto Básico: tres años las muy graves, dos las graves y seis meses las leves.', 'A los tres', 'A los dos', 'A los cinco', 'Al año'],
      ['¿Cuándo prescriben las faltas leves?', 'Artículo 97.1 del Estatuto Básico del Empleado Público.', 'A los seis meses', 'Al mes', 'A los tres meses', 'Al año'],
      ['¿Cuántos días de vacaciones corresponden, como mínimo, por año completo de servicio?', 'Artículo 50.1 del Estatuto Básico del Empleado Público.', '22 días hábiles', '30 días hábiles', '20 días hábiles', '25 días naturales'],
      ['¿Cuál es la duración máxima de la suspensión firme de funciones?', 'Artículo 96.1 c) del Estatuto Básico del Empleado Público.', 'Seis años', 'Tres años', 'Cinco años', 'Diez años'],
    ],
  },
  {
    number: 12, block: 3, title: 'Transparencia y protección de datos',
    questions: [
      ['¿En qué plazo general se resuelve una solicitud de acceso a información pública?', 'Artículo 20.1 de la Ley 19/2013: un mes, ampliable por otro.', 'Un mes', 'Diez días', 'Dos meses', 'Tres meses'],
      ['¿En qué plazo se notifica a la autoridad de control una brecha de datos personales?', 'Artículo 33.1 del RGPD: a más tardar en 72 horas desde que se conoce.', '72 horas', '24 horas', '48 horas', 'Una semana'],
      ['¿Desde qué fecha se aplica el Reglamento General de Protección de Datos?', 'Entró en vigor en 2016 y se aplica desde el 25 de mayo de 2018.', '25 de mayo de 2018', '27 de abril de 2016', '1 de enero de 2019', '6 de diciembre de 2018'],
      ['¿A partir de qué edad puede un menor consentir el tratamiento de sus datos en España?', 'Artículo 7.1 de la Ley Orgánica 3/2018.', '14 años', '12 años', '16 años', '18 años'],
      ['¿Qué órgano estatal vela por el cumplimiento de la Ley de Transparencia?', 'Título III de la Ley 19/2013.', 'El Consejo de Transparencia y Buen Gobierno', 'La Agencia Española de Protección de Datos', 'El Tribunal de Cuentas', 'El Defensor del Pueblo'],
    ],
  },
  { number: 13, block: 4, title: 'Informática básica y sistema operativo' },
  { number: 14, block: 4, title: 'Procesador de textos' },
  { number: 15, block: 4, title: 'Hojas de cálculo' },
  { number: 16, block: 4, title: 'Correo electrónico y trabajo en red' },
]

// Tests ya hechos: hace cuántos días, temas y preguntas por tema
export const PAST_TESTS: { daysAgo: number; topics: number[]; perTopic: number }[] = [
  { daysAgo: 33, topics: [1, 2], perTopic: 5 },
  { daysAgo: 27, topics: [1, 3, 4], perTopic: 4 },
  { daysAgo: 21, topics: [4, 5], perTopic: 5 },
  { daysAgo: 18, topics: [1, 2], perTopic: 5 },
  { daysAgo: 13, topics: [4, 6], perTopic: 5 },
  { daysAgo: 11, topics: [2, 3, 5], perTopic: 4 },
  { daysAgo: 7, topics: [4, 6], perTopic: 5 },
  { daysAgo: 5, topics: [6, 7], perTopic: 5 },
  { daysAgo: 2, topics: [1, 2, 3, 5, 7], perTopic: 3 },
]

// ── Apuntes ───────────────────────────────────────────────────────────────────

const text = (value: string): NoteNode => ({ type: 'text', text: value })
const h = (value: string): NoteNode => ({ type: 'heading', attrs: { level: 2 }, content: [text(value)] })
const p = (value: string): NoteNode => ({ type: 'paragraph', content: [text(value)] })
const ul = (...items: string[]): NoteNode => ({
  type: 'bulletList', content: items.map((item) => ({ type: 'listItem', content: [p(item)] })),
})
const tip = (value: string): NoteNode => ({ type: 'callout', attrs: { icon: '💡', tone: 'idea' }, content: [p(value)] })
const doc = (...content: NoteNode[]): NoteDoc => ({ type: 'doc', content })

export const NOTES: Record<number, NoteDoc> = {
  1: doc(
    h('Fechas clave'),
    ul('31 de octubre de 1978: la aprueban las Cortes.', '6 de diciembre: referéndum.', '27 de diciembre: la sanciona el Rey.', '29 de diciembre: se publica en el BOE y entra en vigor.'),
    h('Estructura'),
    p('169 artículos: título preliminar y diez títulos numerados. Se completa con disposiciones adicionales, transitorias, una derogatoria y una final.'),
    tip('Truco: el día de la Constitución (6 de diciembre) es el del referéndum, no el de la entrada en vigor.'),
  ),
  4: doc(
    h('Composición'),
    ul('Congreso: entre 300 y 400 diputados. La ley electoral los fija en 350.', 'Senado: cuatro senadores por provincia, más los que designan las comunidades autónomas.'),
    h('Funcionamiento'),
    ul('Periodos de sesiones: de septiembre a diciembre y de febrero a junio.', 'Diputación Permanente: mínimo 21 miembros.', 'Veto del Senado: dos meses, o veinte días naturales si es urgente.'),
    tip('Lo que más fallo: 300-400 es lo que dice la Constitución; 350, lo que dice la ley.'),
  ),
  6: doc(
    h('Nulidad y anulabilidad'),
    ul('Nulo de pleno derecho: los casos tasados del artículo 47, como la incompetencia manifiesta por materia o territorio.', 'Anulable: cualquier otra infracción del ordenamiento, incluida la desviación de poder (artículo 48).'),
    h('Eficacia'),
    p('El acto produce efectos desde que se dicta, salvo que diga otra cosa. La notificación se cursa en diez días.'),
  ),
  8: doc(
    h('Los tres recursos'),
    ul('Alzada: ante el superior jerárquico. Un mes para interponerlo y tres para resolverlo.', 'Reposición: potestativo, ante el mismo órgano. Un mes para interponerlo y uno para resolverlo.', 'Extraordinario de revisión: solo contra actos firmes y por causas tasadas.'),
    tip('La reposición es más rápida de resolver (un mes) porque decide el mismo órgano.'),
  ),
}

export const FAQS = [
  { question: '¿Qué puedo hacer en la demo?', answer: 'Estudiar los temas de hoy, hacer tests y ver cómo cambian tus repasos, leer y editar apuntes y mirar el calendario hasta el examen.' },
  { question: '¿Se guarda lo que haga?', answer: 'No. Todo se queda en esta pestaña y desaparece al cerrarla. Para guardar tu progreso, crea tu cuenta gratis.' },
  { question: '¿Los datos son reales?', answer: 'No. La convocatoria, el progreso y los resultados son inventados.' },
]
