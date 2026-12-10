import { zodResolver } from '@hookform/resolvers/zod'
import { useState } from 'react'
import { Controller, useForm } from 'react-hook-form'
import type { User } from '@/features/auth/types'
import { Button } from '@/components/ui/Button'
import { TextField } from '@/components/ui/fields'
import { Alert } from '@/components/ui/states'
import { applyServerErrors } from '@/lib/errors'
import { useUpdateSettings } from '../hooks/useSettings'
import { weekendSettingsSchema, type WeekendSettingsInput } from '../schemas'

const WEEKDAYS = [
  { value: 1, label: 'Mon' },
  { value: 2, label: 'Tue' },
  { value: 3, label: 'Wed' },
  { value: 4, label: 'Thu' },
  { value: 5, label: 'Fri' },
  { value: 6, label: 'Sat' },
  { value: 7, label: 'Sun' },
]

/** Study days and time per day for the weekend plan. The last study day of the week is the practice day. */
export function WeekendSettingsForm({ user }: { user: User }) {
  const update = useUpdateSettings()
  const [formError, setFormError] = useState<string | null>(null)
  const {
    control,
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting, isSubmitSuccessful, isDirty },
    reset,
  } = useForm<WeekendSettingsInput>({
    resolver: zodResolver(weekendSettingsSchema),
    defaultValues: { study_weekdays: user.study_weekdays, study_minutes_per_day: user.study_minutes_per_day },
  })

  const onSubmit = handleSubmit(async (values) => {
    setFormError(null)
    try {
      const saved = await update.mutateAsync(values)
      reset({ study_weekdays: saved.study_weekdays, study_minutes_per_day: saved.study_minutes_per_day })
    } catch (error) {
      setFormError(applyServerErrors(error, setError))
    }
  })

  return (
    <form onSubmit={onSubmit} noValidate className="space-y-5">
      {formError && <Alert>{formError}</Alert>}
      <Controller
        control={control}
        name="study_weekdays"
        render={({ field }) => (
          <fieldset className="space-y-2">
            <legend className="text-sm font-medium">Study days</legend>
            <div className="flex flex-wrap gap-2">
              {WEEKDAYS.map((d) => {
                const checked = field.value.includes(d.value)
                return (
                  <label
                    key={d.value}
                    className={`cursor-pointer rounded-lg border-2 px-3 py-1.5 text-sm font-semibold ${
                      checked ? 'border-slate-900 bg-indigo-200 text-slate-900 shadow-hard-sm dark:border-black' : 'border-slate-300 dark:border-slate-700'
                    }`}
                  >
                    <input
                      type="checkbox"
                      className="sr-only"
                      checked={checked}
                      onChange={() =>
                        field.onChange(checked ? field.value.filter((v) => v !== d.value) : [...field.value, d.value].sort((a, b) => a - b))
                      }
                    />
                    {d.label}
                  </label>
                )
              })}
            </div>
            <p className="text-xs text-slate-500 dark:text-slate-400">
              The last study day of the week is for practice and the weekly assessment; the others are for learning new topics.
            </p>
            {errors.study_weekdays && <p className="text-xs text-red-600 dark:text-red-400">{errors.study_weekdays.message}</p>}
          </fieldset>
        )}
      />
      <div className="max-w-xs">
        <TextField
          label="Minutes per study day"
          type="number"
          min={30}
          max={720}
          step={15}
          error={errors.study_minutes_per_day?.message}
          {...register('study_minutes_per_day', { valueAsNumber: true })}
        />
      </div>
      <div className="flex items-center gap-3">
        <Button type="submit" loading={isSubmitting} disabled={!isDirty}>
          Save weekend settings
        </Button>
        {isSubmitSuccessful && !isDirty && <span className="text-sm text-emerald-600">Saved.</span>}
      </div>
    </form>
  )
}
