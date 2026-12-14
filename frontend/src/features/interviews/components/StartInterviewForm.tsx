import { zodResolver } from '@hookform/resolvers/zod'
import { useEffect, useState } from 'react'
import { Controller, useForm, useWatch } from 'react-hook-form'
import { useNavigate } from 'react-router'
import { Button } from '@/components/ui/Button'
import { SelectField, TextField } from '@/components/ui/fields'
import { Alert } from '@/components/ui/states'
import { AiOffHint } from '@/features/ai/components/AiGate'
import { useAiStatus } from '@/features/ai/hooks/useAi'
import { usePaths } from '@/features/learning-paths/hooks/useLearningPaths'
import type { LearningPath } from '@/features/learning-paths/types'
import { applyServerErrors } from '@/lib/errors'
import { useCreateProfile, useStartSession } from '../hooks/useInterviews'
import { interviewSetupSchema, type InterviewSetupInput } from '../schemas'
import { SENIORITIES, TRACKS, trackInfo, type InterviewTrack } from '../types'

/** The focus paths whose title matches the track, e.g. "PHP interview preparation" for PHP. */
function matchPaths(track: InterviewTrack, paths: LearningPath[]): number[] {
  const keywords = trackInfo(track).keywords
  return paths.filter((p) => keywords.some((k) => p.title.toLowerCase().includes(k))).slice(0, 3).map((p) => p.id)
}

/** Set up and start a mock interview, optionally saving it as a profile with a real interview date. */
export function StartInterviewForm() {
  const navigate = useNavigate()
  const { data: paths = [] } = usePaths()
  const { configured } = useAiStatus()
  const start = useStartSession()
  const createProfile = useCreateProfile()
  const [formError, setFormError] = useState<string | null>(null)

  const {
    control,
    register,
    handleSubmit,
    setValue,
    setError,
    getValues,
    formState: { errors, isSubmitting },
  } = useForm<InterviewSetupInput>({
    resolver: zodResolver(interviewSetupSchema),
    defaultValues: {
      track: 'php',
      seniority: 'mid',
      question_count: 5,
      follow_up_depth: 2,
      duration_minutes: 30,
      include_coding: true,
      learning_path_ids: [],
      save_profile: false,
      name: '',
      target_date: '',
    },
  })
  const [saveProfile, selectedPaths, track] = useWatch({ control, name: ['save_profile', 'learning_path_ids', 'track'] })
  const [pathsTouched, setPathsTouched] = useState(false)

  // Once the paths load, pre-select the ones matching the default track.
  useEffect(() => {
    if (!pathsTouched && paths.length > 0) setValue('learning_path_ids', matchPaths(getValues('track'), paths))
  }, [paths, pathsTouched, setValue, getValues])

  const changeTrack = (track: InterviewTrack) => {
    setValue('track', track)
    setValue('include_coding', trackInfo(track).coding)
    if (!pathsTouched) setValue('learning_path_ids', matchPaths(track, paths))
  }

  const onSubmit = handleSubmit(async (v) => {
    setFormError(null)
    const setup = {
      track: v.track,
      seniority: v.seniority,
      question_count: v.question_count,
      follow_up_depth: v.follow_up_depth,
      duration_minutes: v.duration_minutes,
      include_coding: v.include_coding,
      learning_path_ids: v.learning_path_ids,
    }
    try {
      const session = v.save_profile
        ? await start.mutateAsync({ profile_id: (await createProfile.mutateAsync({ ...setup, name: v.name.trim(), target_date: v.target_date || null })).id })
        : await start.mutateAsync(setup)
      navigate(`/interviews/sessions/${session.id}`)
    } catch (error) {
      setFormError(applyServerErrors(error, setError))
    }
  })

  return (
    <form onSubmit={onSubmit} noValidate className="space-y-5">
      {formError && <Alert>{formError}</Alert>}
      <div className="grid gap-4 sm:grid-cols-2">
        <SelectField label="Track" error={errors.track?.message} value={track} onChange={(e) => changeTrack(e.target.value as InterviewTrack)}>
          {TRACKS.map((t) => (
            <option key={t.value} value={t.value}>
              {t.label}
            </option>
          ))}
        </SelectField>
        <Controller
          control={control}
          name="seniority"
          render={({ field }) => (
            <fieldset className="space-y-1.5">
              <legend className="text-sm font-medium">Level</legend>
              <div className="flex gap-2" role="radiogroup" aria-label="Level">
                {SENIORITIES.map((s) => (
                  <button
                    key={s.value}
                    type="button"
                    role="radio"
                    aria-checked={field.value === s.value}
                    onClick={() => field.onChange(s.value)}
                    className={`flex-1 rounded-lg border-2 px-3 py-1.5 text-sm font-semibold ${
                      field.value === s.value ? 'border-slate-900 bg-indigo-200 text-slate-900 shadow-hard-sm dark:border-black' : 'border-slate-300 dark:border-slate-700'
                    }`}
                  >
                    {s.label}
                  </button>
                ))}
              </div>
            </fieldset>
          )}
        />
      </div>

      <Controller
        control={control}
        name="learning_path_ids"
        render={({ field }) => (
          <fieldset className="space-y-1.5">
            <legend className="text-sm font-medium">Topics from your paths (up to 3)</legend>
            <div className="flex flex-wrap gap-2">
              {paths.map((p) => {
                const checked = field.value.includes(p.id)
                return (
                  <label
                    key={p.id}
                    className={`cursor-pointer rounded-full border-[1.5px] px-3 py-1 text-xs font-semibold ${
                      checked ? 'border-slate-900 bg-indigo-100 text-slate-900 dark:border-black dark:bg-indigo-200' : 'border-slate-300 dark:border-slate-700'
                    } ${!checked && field.value.length >= 3 ? 'opacity-40' : ''}`}
                  >
                    <input
                      type="checkbox"
                      className="sr-only"
                      checked={checked}
                      disabled={!checked && field.value.length >= 3}
                      onChange={() => {
                        setPathsTouched(true)
                        field.onChange(checked ? field.value.filter((id) => id !== p.id) : [...field.value, p.id])
                      }}
                    />
                    {p.title}
                  </label>
                )
              })}
            </div>
            <p className="text-xs text-slate-500 dark:text-slate-400">
              {selectedPaths.length === 0 ? 'None chosen: the interviewer asks general questions about the track.' : 'Questions come from these paths’ topics, ones you have studied first.'}
            </p>
            {errors.learning_path_ids && <p className="text-xs text-red-600">{errors.learning_path_ids.message}</p>}
          </fieldset>
        )}
      />

      <div className="grid gap-4 sm:grid-cols-3">
        <TextField label="Questions" type="number" min={1} max={10} error={errors.question_count?.message} {...register('question_count', { valueAsNumber: true })} />
        <TextField label="Follow-ups per question" type="number" min={0} max={3} error={errors.follow_up_depth?.message} {...register('follow_up_depth', { valueAsNumber: true })} />
        <TextField label="Minutes" type="number" min={10} max={90} error={errors.duration_minutes?.message} {...register('duration_minutes', { valueAsNumber: true })} />
      </div>

      <label className="flex items-start gap-3 text-sm">
        <input type="checkbox" className="mt-0.5" {...register('include_coding')} />
        <span>
          <span className="font-medium">Include coding questions</span>
          <span className="block text-slate-500 dark:text-slate-400">Solve them in the code editor (JavaScript and Python can be run) and state the time and space complexity.</span>
        </span>
      </label>

      <div className="space-y-3 rounded-xl border-[1.5px] border-slate-300 p-4 dark:border-slate-800">
        <label className="flex items-center gap-3 text-sm font-medium">
          <input type="checkbox" {...register('save_profile')} />
          Save as a profile (e.g. for a real interview)
        </label>
        {saveProfile && (
          <div className="grid gap-4 sm:grid-cols-2">
            <TextField label="Profile name" placeholder="Acme – Laravel developer" error={errors.name?.message} {...register('name')} />
            <TextField label="Interview date (optional)" type="date" error={errors.target_date?.message} {...register('target_date')} />
          </div>
        )}
      </div>

      <div className="flex flex-wrap items-center gap-3">
        <Button type="submit" loading={isSubmitting} disabled={!configured}>
          Start interview
        </Button>
        {isSubmitting && <span className="text-sm text-slate-500">The interviewer is preparing the first question…</span>}
      </div>
      <AiOffHint />
    </form>
  )
}
