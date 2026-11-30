import { useId, useState } from 'react'
import { useFormContext, useWatch } from 'react-hook-form'
import { SelectField, TextField } from '@/components/ui/fields'
import { usePath, usePaths } from '@/features/learning-paths/hooks/useLearningPaths'
import { QUESTION_TYPES } from '@/features/questions/types'
import type { QuizSettingsInput } from '../schemas'
import { SCOPE_LABELS, type QuizScope } from '../types'

const selectClass =
  'block w-full rounded-md border-0 bg-white py-2 text-sm ring-1 ring-slate-300 ring-inset disabled:opacity-50 dark:bg-slate-900 dark:ring-slate-700'

/** Path, then optionally a module, then optionally a topic. The most specific choice is the scope. */
function ScopeSelects() {
  const { setValue } = useFormContext<QuizSettingsInput>()
  const ids = { path: useId(), module: useId(), topic: useId() }
  const [pathId, setPathId] = useState(0)
  const [moduleId, setModuleId] = useState(0)
  const [topicId, setTopicId] = useState(0)
  const { data: paths = [] } = usePaths()
  const { data: tree, isFetching } = usePath(pathId, pathId > 0)
  const module = tree?.modules.find((m) => m.id === moduleId)

  const apply = (path: number, mod: number, topic: number) => {
    setPathId(path)
    setModuleId(mod)
    setTopicId(topic)
    const [type, id] = topic ? (['topic', topic] as const) : mod ? (['module', mod] as const) : (['learning_path', path] as const)
    setValue('scope_type', type)
    setValue('scope_id', id, { shouldDirty: true, shouldValidate: id > 0 })
  }

  return (
    <div className="grid gap-2 sm:grid-cols-3">
      <div>
        <label htmlFor={ids.path} className="sr-only">
          Learning path
        </label>
        <select id={ids.path} value={pathId} onChange={(e) => apply(Number(e.target.value), 0, 0)} className={selectClass}>
          <option value={0}>Choose a learning path…</option>
          {paths.map((p) => (
            <option key={p.id} value={p.id}>
              {p.title}
            </option>
          ))}
        </select>
      </div>
      <div>
        <label htmlFor={ids.module} className="sr-only">
          Module
        </label>
        <select id={ids.module} value={moduleId} disabled={!tree || isFetching} onChange={(e) => apply(pathId, Number(e.target.value), 0)} className={selectClass}>
          <option value={0}>Whole path</option>
          {tree?.modules.map((m) => (
            <option key={m.id} value={m.id}>
              {m.title}
            </option>
          ))}
        </select>
      </div>
      <div>
        <label htmlFor={ids.topic} className="sr-only">
          Topic
        </label>
        <select id={ids.topic} value={topicId} disabled={!module} onChange={(e) => apply(pathId, moduleId, Number(e.target.value))} className={selectClass}>
          <option value={0}>Whole module</option>
          {module?.topics.flatMap((t) => [
            <option key={t.id} value={t.id}>
              {t.title}
            </option>,
            ...t.subtopics.map((s) => (
              <option key={s.id} value={s.id}>
                — {s.title}
              </option>
            )),
          ])}
        </select>
      </div>
    </div>
  )
}

/** What to quiz on and how: scope, number of questions, mode, time limit, difficulty and formats. */
export function QuizSettingsFields({ initialScope }: { initialScope?: QuizScope }) {
  const { register, formState } = useFormContext<QuizSettingsInput>()
  const { errors } = formState
  const mode = useWatch<QuizSettingsInput, 'mode'>({ name: 'mode' })
  const [changingScope, setChangingScope] = useState(!initialScope)

  return (
    <div className="space-y-5">
      <div className="space-y-1.5">
        <span className="block text-sm font-medium">Quiz me on</span>
        {changingScope ? (
          <ScopeSelects />
        ) : (
          <div className="flex items-center gap-2 text-sm">
            <span className="rounded-md bg-slate-100 px-2.5 py-1 dark:bg-slate-800">
              {initialScope?.title ?? 'A deleted scope'} <span className="text-slate-500">· {initialScope && SCOPE_LABELS[initialScope.type]}</span>
            </span>
            <button type="button" onClick={() => setChangingScope(true)} className="text-indigo-600 hover:underline dark:text-indigo-400">
              Change
            </button>
          </div>
        )}
        {errors.scope_id && <p className="text-xs text-red-600 dark:text-red-400">{errors.scope_id.message}</p>}
      </div>

      <div className="grid gap-4 sm:grid-cols-3">
        <TextField label="Questions" type="number" min={1} max={50} error={errors.question_count?.message} {...register('question_count', { valueAsNumber: true })} />
        <SelectField label="Mode" hint={mode === 'practice' ? 'Untimed, for learning.' : 'Can be timed.'} {...register('mode')}>
          <option value="practice">Practice</option>
          <option value="assessment">Assessment</option>
        </SelectField>
        {mode === 'assessment' && (
          <TextField
            label="Time limit (minutes)"
            type="number"
            min={1}
            max={240}
            placeholder="No limit"
            error={errors.time_limit_minutes?.message}
            {...register('time_limit_minutes', { valueAsNumber: true })}
          />
        )}
      </div>

      <div className="grid gap-4 sm:grid-cols-2">
        <SelectField label="Easiest" {...register('difficulty_min', { valueAsNumber: true })}>
          <option value="">Any</option>
          {[1, 2, 3, 4, 5].map((d) => (
            <option key={d} value={d}>
              {d}
            </option>
          ))}
        </SelectField>
        <SelectField label="Hardest" error={errors.difficulty_max?.message} {...register('difficulty_max', { valueAsNumber: true })}>
          <option value="">Any</option>
          {[1, 2, 3, 4, 5].map((d) => (
            <option key={d} value={d}>
              {d}
            </option>
          ))}
        </SelectField>
      </div>

      <fieldset>
        <legend className="text-sm font-medium">
          Answer formats <span className="font-normal text-slate-500">· none checked = all</span>
        </legend>
        <div className="mt-2 flex flex-wrap gap-x-5 gap-y-2">
          {QUESTION_TYPES.map((t) => (
            <label key={t.value} className="flex items-center gap-2 text-sm">
              <input type="checkbox" value={t.value} className="size-4 accent-indigo-600" {...register('types')} />
              {t.label}
            </label>
          ))}
        </div>
      </fieldset>
    </div>
  )
}
