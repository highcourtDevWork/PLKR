import type { TreeModule } from './types'

/** The topics and subtopics of a module, in reading order. */
export function moduleLessons(module: TreeModule) {
  return module.topics.flatMap((t) => [t, ...t.subtopics])
}
