import type { ComponentType } from 'react'
import type { RouteObject } from 'react-router'
import { FullPageSpinner } from '@/components/ui/Spinner'
import { GuestRoute, ProtectedRoute } from './guards'
import { AppLayout } from './layouts/AppLayout'
import { AuthLayout } from './layouts/AuthLayout'
import { RouteError } from './RouteError'

// Each page is its own chunk.
const page = (load: () => Promise<{ default: ComponentType }>) => async () => ({ Component: (await load()).default })

export const routes: RouteObject[] = [
  {
    HydrateFallback: FullPageSpinner,
    ErrorBoundary: RouteError,
    children: [
      {
        element: <GuestRoute />,
        children: [
          {
            element: <AuthLayout />,
            children: [
              { path: '/login', lazy: page(() => import('@/features/auth/pages/LoginPage')) },
              { path: '/register', lazy: page(() => import('@/features/auth/pages/RegisterPage')) },
              { path: '/forgot-password', lazy: page(() => import('@/features/auth/pages/ForgotPasswordPage')) },
              { path: '/reset-password', lazy: page(() => import('@/features/auth/pages/ResetPasswordPage')) },
            ],
          },
        ],
      },
      {
        element: <ProtectedRoute />,
        children: [
          // Full-focus review session: outside the app shell (no sidebar or topbar).
          { path: '/review', lazy: page(() => import('@/features/revision/pages/ReviewSessionPage')) },
          {
            element: <AppLayout />,
            children: [
              { path: '/', lazy: page(() => import('@/features/dashboard/pages/DashboardPage')) },
              { path: '/weekend', lazy: page(() => import('@/features/weekend/pages/WeekendPage')) },
              { path: '/weekend/history', lazy: page(() => import('@/features/weekend/pages/WeekHistoryPage')) },
              { path: '/weekend/:planId', lazy: page(() => import('@/features/weekend/pages/WeekPlanPage')) },
              { path: '/paths', lazy: page(() => import('@/features/learning-paths/pages/PathsPage')) },
              { path: '/paths/:pathId', lazy: page(() => import('@/features/learning-paths/pages/PathPage')) },
              { path: '/topics/:topicId', lazy: page(() => import('@/features/learning-paths/pages/TopicPage')) },
              { path: '/notes', lazy: page(() => import('@/features/notes/pages/NotesPage')) },
              { path: '/notes/new', lazy: page(() => import('@/features/notes/pages/NoteEditorPage')) },
              { path: '/notes/:noteId', lazy: page(() => import('@/features/notes/pages/NoteEditorPage')) },
              { path: '/questions', lazy: page(() => import('@/features/questions/pages/QuestionsPage')) },
              { path: '/questions/new', lazy: page(() => import('@/features/questions/pages/QuestionEditorPage')) },
              { path: '/questions/review', lazy: page(() => import('@/features/questions/pages/QuestionReviewPage')) },
              { path: '/questions/:questionId', lazy: page(() => import('@/features/questions/pages/QuestionEditorPage')) },
              { path: '/review/schedules', lazy: page(() => import('@/features/revision/pages/SchedulesPage')) },
              { path: '/flashcards', lazy: page(() => import('@/features/revision/pages/FlashcardsPage')) },
              { path: '/flashcards/new', lazy: page(() => import('@/features/revision/pages/FlashcardEditorPage')) },
              { path: '/flashcards/:flashcardId', lazy: page(() => import('@/features/revision/pages/FlashcardEditorPage')) },
              { path: '/quizzes', lazy: page(() => import('@/features/quizzes/pages/QuizzesPage')) },
              { path: '/quizzes/history', lazy: page(() => import('@/features/quizzes/pages/QuizHistoryPage')) },
              { path: '/quizzes/attempts/:attemptId', lazy: page(() => import('@/features/quizzes/pages/QuizAttemptPage')) },
              { path: '/interviews', lazy: page(() => import('@/features/interviews/pages/InterviewsPage')) },
              { path: '/interviews/sessions/:sessionId', lazy: page(() => import('@/features/interviews/pages/InterviewSessionPage')) },
              { path: '/english', lazy: page(() => import('@/features/english/pages/EnglishPage')) },
              { path: '/english/vocabulary', lazy: page(() => import('@/features/english/pages/VocabularyPage')) },
              { path: '/english/practice/:kind', lazy: page(() => import('@/features/english/pages/PracticePage')) },
              { path: '/english/submissions/:submissionId', lazy: page(() => import('@/features/english/pages/SubmissionPage')) },
              { path: '/assistant/:conversationId?', lazy: page(() => import('@/features/ai/pages/AssistantPage')) },
              { path: '/settings', lazy: page(() => import('@/features/settings/pages/SettingsPage')) },
              { path: '*', lazy: page(() => import('./NotFoundPage')) },
            ],
          },
        ],
      },
    ],
  },
]
