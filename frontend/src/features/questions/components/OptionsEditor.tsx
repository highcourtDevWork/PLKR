import { useFieldArray, useWatch, type Control, type UseFormRegister, type UseFormSetValue } from 'react-hook-form'
import { Button } from '@/components/ui/Button'
import { IconButton } from '@/features/learning-paths/components/IconButton'
import type { QuestionInput } from '../schemas'
import type { QuestionType } from '../types'

interface OptionsEditorProps {
  type: QuestionType
  control: Control<QuestionInput>
  register: UseFormRegister<QuestionInput>
  setValue: UseFormSetValue<QuestionInput>
  error?: string
}

const inputClass =
  'block w-full rounded-md border-0 bg-white px-3 py-1.5 text-sm ring-1 ring-slate-300 ring-inset focus:ring-2 focus:ring-indigo-600 dark:bg-slate-900 dark:ring-slate-700'

/**
 * Answer options of a choice question. Single choice and true/false mark the correct option with a radio
 * (choosing one clears the others), multiple choice with checkboxes. True/false has fixed options.
 */
export function OptionsEditor({ type, control, register, setValue, error }: OptionsEditorProps) {
  const { fields, append, remove } = useFieldArray({ control, name: 'options' })
  const options = useWatch({ control, name: 'options' })
  const single = type !== 'multi_choice'
  const fixed = type === 'true_false'

  // Only the is_correct flags change, so text typed into the options is kept.
  const markCorrect = (index: number, checked: boolean) => {
    options.forEach((option, i) => {
      if (i === index) setValue(`options.${i}.is_correct`, checked, { shouldDirty: true, shouldValidate: true })
      else if (single && checked && option.is_correct) setValue(`options.${i}.is_correct`, false, { shouldDirty: true })
    })
  }

  return (
    <fieldset className="space-y-2">
      <legend className="mb-1.5 text-sm font-medium">
        Options <span className="font-normal text-slate-500">· {single ? 'mark the correct answer' : 'mark every correct answer'}</span>
      </legend>
      {fields.map((field, i) => (
        <div key={field.id} className="flex items-start gap-2">
          <input
            type={single ? 'radio' : 'checkbox'}
            name="correct-option"
            checked={options[i]?.is_correct ?? false}
            onChange={(e) => markCorrect(i, e.target.checked)}
            aria-label={`Option ${i + 1} is correct`}
            className="mt-2.5 size-4 accent-emerald-600"
          />
          <div className="grid flex-1 gap-1.5 sm:grid-cols-[1fr_1fr]">
            <input {...register(`options.${i}.body`)} readOnly={fixed} aria-label={`Option ${i + 1}`} placeholder={`Option ${i + 1}`} className={inputClass} />
            <input
              {...register(`options.${i}.explanation`)}
              aria-label={`Why option ${i + 1} is right or wrong`}
              placeholder="Why (optional)"
              className={inputClass}
            />
          </div>
          {!fixed && (
            <IconButton label={`Remove option ${i + 1}`} onClick={() => remove(i)} disabled={fields.length <= 2} className="mt-1">
              ✕
            </IconButton>
          )}
        </div>
      ))}
      {!fixed && fields.length < 10 && (
        <Button variant="ghost" onClick={() => append({ body: '', is_correct: false, explanation: '' })}>
          + Add option
        </Button>
      )}
      {error && <p className="text-xs text-red-600 dark:text-red-400">{error}</p>}
    </fieldset>
  )
}
