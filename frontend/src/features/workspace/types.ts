/** Mirrors App\Http\Resources\V1\Workspace\* (docs/api/workspace.md). */

export type CodeLanguage = 'php' | 'javascript' | 'typescript' | 'python' | 'html' | 'sql' | 'java' | 'cpp'

export interface Diagram {
  id: number
  topic_id: number
  title: string
  /** Mermaid definition. */
  source: string
  created_at: string
  updated_at: string
}

export interface CodeSolution {
  id: number
  topic_id: number
  title: string
  language: CodeLanguage
  code: string
  /** Latest AI review (Markdown). */
  review: string | null
  reviewed_at: string | null
  created_at: string
  updated_at: string
}

/** How a language's Run button works: in a worker with console output, as a page preview, or not at all. */
export type RunMode = 'console' | 'preview' | 'none'

export const LANGUAGES: { value: CodeLanguage; label: string; run: RunMode; starter: string }[] = [
  { value: 'javascript', label: 'JavaScript', run: 'console', starter: "function solve(input) {\n  return input\n}\n\nconsole.log(solve([1, 2, 3]))\n" },
  { value: 'python', label: 'Python', run: 'console', starter: 'def solve(nums):\n    return nums\n\n\nprint(solve([1, 2, 3]))\n' },
  { value: 'php', label: 'PHP', run: 'none', starter: '<?php\n\nfunction solve(array $nums): array\n{\n    return $nums;\n}\n\nprint_r(solve([1, 2, 3]));\n' },
  { value: 'html', label: 'HTML/CSS/JS', run: 'preview', starter: '<!DOCTYPE html>\n<html>\n<head>\n<style>\n  body { font-family: sans-serif; }\n</style>\n</head>\n<body>\n  <h1>Hello</h1>\n  <script>\n    document.querySelector("h1").textContent += ", LearnOS!"\n  </script>\n</body>\n</html>\n' },
  { value: 'typescript', label: 'TypeScript', run: 'none', starter: 'function solve(nums: number[]): number[] {\n  return nums\n}\n' },
  { value: 'sql', label: 'SQL', run: 'none', starter: 'SELECT name, salary\nFROM employees\nORDER BY salary DESC\nLIMIT 1 OFFSET 1;\n' },
  { value: 'java', label: 'Java', run: 'none', starter: 'class Solution {\n    public int[] solve(int[] nums) {\n        return nums;\n    }\n}\n' },
  { value: 'cpp', label: 'C++', run: 'none', starter: '#include <vector>\nusing namespace std;\n\nvector<int> solve(vector<int>& nums) {\n    return nums;\n}\n' },
]

export const languageInfo = (value: CodeLanguage) => LANGUAGES.find((l) => l.value === value) ?? LANGUAGES[0]

export const DIAGRAM_STARTER = 'flowchart LR\n  A["Browser"] --> B["Web server"]\n  B --> C["Application"]\n  C --> D[("Database")]\n'

/** Mirrors App\Http\Requests\V1\Workspace limits. */
export const LIMITS = { title: 150, source: 20000, code: 50000 } as const
