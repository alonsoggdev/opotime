export const DEMO_TOPIC_TITLES = [
  "Representación y comunicación de la información.",
  "Elementos funcionales de un ordenador digital.",
  "Componentes, estructura y funcionamiento de la Unidad Central de Proceso.",
  "Memoria interna. Tipos. Direccionamiento. Características y funciones.",
  "Microprocesadores. Estructura. Tipos. Comunicación con el exterior.",
  "Sistemas de almacenamiento externo. Tipos. Características y funcionamiento.",
  "Dispositivos periféricos de entrada/salida. Características y funcionamiento.",
  "Hardware comercial de un ordenador. Placa base. Tarjetas controladoras de dispositivos y de entrada/salida.",
  "Lógica de circuitos. Circuitos combinacionales y secuenciales.",
  "Representación interna de los datos.",
  "Organización lógica de los datos. Estructuras estáticas.",
  "Organización lógica de los datos. Estructuras dinámicas.",
  "Ficheros. Tipos. Características. Organizaciones.",
  "Utilización de ficheros según su organización.",
  "Sistemas operativos. Componentes. Estructura. Funciones. Tipos.",
  "Sistemas operativos: Gestión de procesos.",
  "Sistemas operativos: Gestión de memoria.",
  "Sistemas operativos: Gestión de entradas/salidas.",
  "Sistemas operativos: Gestión de archivos y dispositivos.",
  "Explotación y Administración de sistemas operativos monousuario y multiusuario.",
  "Sistemas informáticos. Estructura física y funcional.",
  "Planificación y explotación de sistemas informáticos. Configuración. Condiciones de instalación. Medidas de seguridad. Procedimientos de uso.",
  "Diseño de algoritmos. Técnicas descriptivas.",
  "Lenguajes de programación. Tipos. Características.",
  "Programación estructurada. Estructuras básicas. Funciones y Procedimientos.",
  "Programación modular. Diseño de funciones. Recursividad. Librerías.",
  "Programación orientada a objetos. Objetos. Clases. Herencia. Polimorfismo. Lenguajes.",
  "Programación en tiempo real. Interrupciones. Sincronización y comunicación entre tareas. Lenguajes.",
  "Utilidades para el desarrollo y prueba de programas. Compiladores. Intérpretes. Depuradores.",
  "Prueba y documentación de programas. Técnicas.",
  "Lenguaje C: Características generales. Elementos del lenguaje. Estructura de un programa. Funciones de librería y usuario. Entorno de compilación. Herramientas para la elaboración y depuración de programas en lenguaje C.",
  "Lenguaje C: Manipulación de estructuras de datos dinámicas y estáticas. Entrada y salida de datos. Gestión de punteros. Punteros a funciones.",
  "Programación en lenguaje ensamblador. Instrucciones básicas. Formatos. Direccionamientos.",
  "Sistemas gestores de base de datos. Funciones. Componentes. Arquitecturas de referencia y operacionales. Tipos de sistemas.",
  "La definición de datos. Niveles de descripción. Lenguajes. Diccionario de datos.",
  "La manipulación de datos. Operaciones. Lenguajes. Optimización de consultas.",
  "Modelo de datos jerárquico y en red. Estructuras. Operaciones.",
  "Modelo de datos relacional. Estructuras. Operaciones. Álgebra relacional.",
  "Lenguajes para la definición y manipulación de datos en sistemas de base de datos relacionales. Tipos. Características. Lenguaje SQL.",
  "Diseño de bases de datos relacionales.",
  "Utilidades de los sistemas gestores de base de datos para el desarrollo de aplicaciones. Tipos. Características.",
  "Sistemas de base de datos distribuidos.",
  "Administración de sistemas de base de datos.",
  "Técnicas y procedimientos para la seguridad de los datos.",
  "Sistemas de información. Tipos. Características. Sistemas de información en la empresa.",
  "Aplicaciones informáticas de propósito general y para la gestión empresarial. Tipos. Funciones. Características.",
  "Instalación y explotación de aplicaciones informáticas. Compartición de datos.",
  "Ingeniería del software. Ciclo de desarrollo del software. Tipos de ciclos de desarrollo. Metodologías de desarrollo. Características distintivas de las principales metodologías utilizadas en la Unión Europea.",
  "Análisis de sistemas: Modelización de tratamientos. Modelo de flujo de datos y control. Técnicas descriptivas. Documentación.",
  "Análisis de sistemas: Modelización conceptual de datos. Técnicas descriptivas. Documentación.",
  "Análisis de sistemas: Especificación funcional del sistema. Búsqueda y descripción de requisitos funcionales. Especificación de soluciones técnicas. Análisis de viabilidad técnica y económica.",
  "Diseño lógico de funciones. Definición de funciones. Descomposición modular. Técnicas descriptivas. Documentación.",
  "Diseño lógico de datos. Transformación del modelo conceptual a modelos lógicos. Análisis relacional de datos. Documentación.",
  "Diseño de interfaces de usuario: Criterios de diseño. Descripción de interfaces. Documentación. Herramientas para la construcción de interfaces.",
  "Diseño físico de datos y funciones. Criterios de diseño. Documentación.",
  "Análisis y diseño orientado a objetos.",
  "Calidad del software. Factores y métricas. Estrategias de prueba.",
  "Ayudas automatizadas para el desarrollo de software (herramientas CASE). Tipos. Estructura. Prestaciones.",
  "Gestión y control de proyectos informáticos. Estimación de recursos. Planificación temporal y organizativa. Seguimiento.",
  "Sistemas basados en el conocimiento. Representación del conocimiento. Componentes y arquitectura.",
  "Redes y servicios de comunicaciones.",
  "Arquitecturas de sistemas de comunicaciones. Arquitecturas basadas en niveles. Estándares.",
  "Funciones y servicios del nivel físico. Tipos y medios de transmisión. Adaptación al medio de transmisión. Limitaciones a la transmisión. Estándares.",
  "Funciones y servicios del nivel de enlace. Técnicas. Protocolos.",
  "Funciones y servicios del nivel de red y del nivel de transporte. Técnicas. Protocolos.",
  "Funciones y servicios en niveles sesión, presentación y aplicación. Protocolos. Estándares.",
  "Redes de área local. Componentes. Topologías. Estándares. Protocolos.",
  "Software de sistemas en red. Componentes. Funciones. Estructura.",
  "Integración de sistemas. Medios de interconexión. Estándares. Protocolos de acceso a redes de área extensa.",
  "Diseño de sistemas en red local. Parámetros de diseño. Instalación y configuración de sistemas en red local.",
  "Explotación y administración de sistemas en red local. Facilidades de gestión.",
  "La seguridad en sistemas en red: Servicios de seguridad. Técnicas y sistemas de protección. Estándares.",
  "Evaluación y mejora de prestaciones en un sistema en red. Técnicas y procedimientos de medidas.",
  "Sistemas multimedia.",
]

export function buildDemoTopics() {
  const numBlocks = 7
  const count = DEMO_TOPIC_TITLES.length

  // Distribución equilibrada + shuffle Fisher-Yates
  const assignments: number[] = []
  for (let b = 1; b <= numBlocks; b++) {
    const needed = Math.ceil(count / numBlocks)
    for (let i = 0; i < needed && assignments.length < count; i++) {
      assignments.push(b)
    }
  }
  for (let i = assignments.length - 1; i > 0; i--) {
    const j = Math.floor(Math.random() * (i + 1))
    ;[assignments[i], assignments[j]] = [assignments[j], assignments[i]]
  }

  return DEMO_TOPIC_TITLES.map((title, i) => ({
    title,
    topic_number: i + 1,
    category: `Bloque ${assignments[i]}`,
  }))
}
