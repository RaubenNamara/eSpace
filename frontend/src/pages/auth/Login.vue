<template>
  <main
    class="relative min-h-screen overflow-hidden bg-[#f2ebe2] font-sans text-slate-900 dark:bg-slate-950 dark:text-white"
  >
    <div class="relative z-10 flex min-h-screen w-full flex-col lg:flex-row">
      <section
        class="relative isolate flex h-56 w-full shrink-0 flex-col justify-between overflow-hidden px-6 py-5 text-white sm:h-72 sm:px-8 sm:py-7 lg:h-auto lg:min-h-screen lg:w-[54%] lg:px-12 lg:py-10 xl:px-16"
        aria-labelledby="login-hero-title"
        aria-roledescription="carousel"
      >
        <div class="absolute inset-0" aria-hidden="true">
          <img
            v-for="(slide, index) in loginSlides"
            :key="slide"
            :src="slide"
            alt=""
            :fetchpriority="index === 0 ? 'high' : 'auto'"
            :loading="index === 0 ? 'eager' : 'lazy'"
            class="login-hero-image absolute inset-0 h-full w-full object-cover object-center"
            :class="{ 'is-active': activeLoginSlide === index }"
          />
        </div>
        <div class="absolute inset-0 bg-gradient-to-r from-indigo-950/85 via-indigo-950/45 to-indigo-950/15 lg:from-indigo-950/80 lg:via-indigo-950/40 lg:to-indigo-950/5"></div>
        <div class="absolute inset-x-0 bottom-0 h-2/3 bg-gradient-to-t from-indigo-950/65 to-transparent"></div>

        <router-link to="/" aria-label="Tusome home" class="relative z-10 w-fit">
          <Wordmark size="lg" light />
        </router-link>

        <div class="relative z-10 max-w-xl">
          <p class="mb-2 text-[11px] font-bold uppercase tracking-[0.2em] text-gold-300 sm:text-xs">
            Your digital school
          </p>
          <h1 id="login-hero-title" class="font-heading text-2xl font-bold leading-tight sm:text-3xl lg:text-5xl">
            Learn, teach and grow <span class="text-gold-300">together.</span>
          </h1>
          <p class="mt-3 hidden max-w-lg text-sm leading-6 text-white/85 sm:block lg:text-base">
            Lessons, live classes and learning resources—all connected in one place.
          </p>
          <div class="mt-3 flex items-center gap-2" role="group" aria-label="Login background slideshow controls">
            <button
              type="button"
              class="flex h-8 w-8 items-center justify-center rounded-full border border-white/35 bg-white/10 text-sm text-white transition hover:bg-white/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white"
              aria-label="Previous background picture"
              @click="showPreviousLoginSlide"
            >
              <span aria-hidden="true">&lsaquo;</span>
            </button>
            <button
              v-for="(slide, index) in loginSlides"
              :key="slide"
              type="button"
              class="h-2.5 rounded-full transition-all focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-indigo-950"
              :class="activeLoginSlide === index ? 'w-6 bg-white' : 'w-2.5 bg-white/55 hover:bg-white/80'"
              :aria-label="`Show background picture ${index + 1}`"
              :aria-pressed="activeLoginSlide === index"
              @click="activeLoginSlide = index"
            ></button>
            <button
              type="button"
              class="flex h-8 w-8 items-center justify-center rounded-full border border-white/35 bg-white/10 text-sm text-white transition hover:bg-white/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white"
              aria-label="Next background picture"
              @click="showNextLoginSlide"
            >
              <span aria-hidden="true">&rsaquo;</span>
            </button>
            <button
              type="button"
              class="ml-1 rounded-full border border-white/35 bg-white/10 px-2.5 py-1 text-xs font-semibold text-white transition hover:bg-white/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white"
              :aria-label="isLoginSlideRotationRunning ? 'Pause background slideshow' : 'Play background slideshow'"
              @click="toggleLoginSlideRotation"
            >
              {{ isLoginSlideRotationRunning ? 'Pause' : 'Play' }}
            </button>
          </div>
        </div>
      </section>

      <section
        class="relative isolate flex min-h-screen w-full flex-1 items-center justify-center overflow-hidden bg-[#f2ebe2] px-4 py-8 dark:bg-slate-950 sm:px-8 lg:w-[46%] lg:px-8"
      >
        <div class="login-orb login-orb-one" aria-hidden="true"></div>
        <div class="login-orb login-orb-two" aria-hidden="true"></div>
        <div class="login-orb login-orb-three" aria-hidden="true"></div>

        <div class="relative z-10 w-full max-w-[480px] animate-card-in">

          <!-- Login card -->
          <div
            class="login-glass-card rounded-[32px] border border-white/65 bg-[#f7f1e9]/75 p-6 shadow-[16px_20px_52px_-22px_rgba(83,62,40,0.38)] ring-1 ring-white/55 backdrop-blur-2xl dark:border-white/10 dark:bg-slate-900/65 dark:ring-white/5 sm:p-9"
          >
            <!-- Back to home -->
            <router-link
              to="/"
              class="mb-5 inline-flex items-center gap-1.5 text-sm font-semibold text-[#78685b] transition hover:text-indigo-700 dark:text-slate-400 dark:hover:text-indigo-300"
            >
              <svg
                class="h-4 w-4"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  stroke-width="2"
                  d="M10 19l-7-7m0 0l7-7m-7 7h18"
                />
              </svg>
              Back to home
            </router-link>

            <!-- Heading -->
            <div class="mb-7">
              <div
                class="mb-4 inline-flex items-center gap-2 rounded-full border border-indigo-200/70 bg-indigo-50/80 px-3.5 py-1.5 text-xs font-bold uppercase tracking-[0.12em] text-indigo-700 shadow-sm dark:border-indigo-400/20 dark:bg-indigo-400/10 dark:text-indigo-300"
              >
                <span class="h-1.5 w-1.5 rounded-full bg-gold-500"></span>
                Secure school access
              </div>

              <h2
                class="font-serif text-3xl font-bold tracking-tight text-[#30231d] dark:text-white sm:text-4xl"
              >
                Welcome back
              </h2>

              <p class="mt-2 text-sm leading-6 text-[#76675d] dark:text-slate-400">
                Sign in to your Tusome learning space.
              </p>
            </div>

            <form class="space-y-5" @submit.prevent="handleLogin">
              <!-- Username -->
              <div>
                <label
                  for="identifier"
                  class="mb-2 block text-sm font-semibold text-[#5b4c42] dark:text-slate-300"
                >
                  Username, Email or Reg No
                </label>

                <div
                  class="login-field group relative overflow-hidden rounded-2xl border border-white/80 transition-all duration-200 focus-within:border-indigo-500 focus-within:ring-4 focus-within:ring-indigo-600/15 dark:border-white/10"
                >
                  <input
                    id="identifier"
                    ref="identifierInput"
                    :value="form.identifier"
                    @input="onIdentifierInput"
                    type="text"
                    name="identifier"
                    autocomplete="username"
                    placeholder="Enter your username, email or Reg No"
                    required
                    :disabled="isLoading"
                    class="block w-full border-0 bg-transparent py-3.5 pl-4 pr-4 text-sm text-slate-900 outline-none ring-0 placeholder:text-slate-400 focus:border-0 focus:outline-none focus:ring-0 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-transparent dark:text-white dark:placeholder:text-slate-500"
                  />
                </div>
              </div>

              <!-- Password -->
              <div>
                <div class="mb-2 flex items-center justify-between gap-4">
                  <label
                    for="password"
                    class="block text-sm font-semibold text-[#5b4c42] dark:text-slate-300"
                  >
                    Password
                  </label>

                  <router-link
                    to="/forgot-password"
                    class="text-sm font-semibold text-indigo-600 transition hover:text-indigo-700 hover:underline dark:text-indigo-400 dark:hover:text-indigo-300"
                  >
                    Forgot password?
                  </router-link>
                </div>

                <div
                  class="login-field group relative overflow-hidden rounded-2xl border border-white/80 transition-all duration-200 focus-within:border-indigo-500 focus-within:ring-4 focus-within:ring-indigo-600/15 dark:border-white/10"
                >
                  <input
                    id="password"
                    v-model="form.password"
                    :type="showPassword ? 'text' : 'password'"
                    name="password"
                    autocomplete="current-password"
                    placeholder="Enter your password"
                    required
                    :disabled="isLoading"
                    class="block w-full border-0 bg-transparent py-3.5 pl-4 pr-20 text-sm text-slate-900 outline-none ring-0 placeholder:text-slate-400 focus:border-0 focus:outline-none focus:ring-0 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-transparent dark:text-white dark:placeholder:text-slate-500"
                  />

                  <button
                    type="button"
                    class="absolute right-2 top-1/2 z-10 -translate-y-1/2 rounded-xl border border-white/80 bg-white/55 px-3 py-1.5 text-xs font-semibold text-[#5b4c42] shadow-[3px_3px_8px_rgba(114,89,67,0.12),-3px_-3px_8px_rgba(255,255,255,0.8)] outline-none transition-colors hover:bg-white/80 focus-visible:ring-2 focus-visible:ring-indigo-500 dark:border-white/10 dark:bg-slate-800/80 dark:text-slate-200 dark:hover:bg-slate-700"
                    :aria-label="showPassword ? 'Hide password' : 'Show password'"
                    :title="showPassword ? 'Hide password' : 'Show password'"
                    @click="showPassword = !showPassword"
                  >
                    {{ showPassword ? 'Hide' : 'Show' }}
                  </button>
                </div>
              </div>

              <!-- Remember me -->
              <div class="flex items-center">
                <input
                  id="remember"
                  v-model="form.remember"
                  type="checkbox"
                  name="remember"
                  :disabled="isLoading"
                  class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:border-slate-600 dark:bg-slate-800 dark:focus:ring-offset-slate-800 disabled:cursor-not-allowed"
                />

                <label
                  for="remember"
                  class="ml-2.5 cursor-pointer text-sm font-medium text-slate-600 dark:text-slate-300"
                >
                  Keep me signed in
                </label>
              </div>

              <!-- Error message -->
              <transition name="alert">
                <div
                  v-if="error"
                  role="alert"
                  aria-live="polite"
                  class="flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3.5 dark:border-red-500/30 dark:bg-red-500/10"
                >
                  <div
                    class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-red-100 text-red-600 dark:bg-red-500/20 dark:text-red-400"
                  >
                    <svg
                      class="h-4 w-4"
                      fill="none"
                      stroke="currentColor"
                      viewBox="0 0 24 24"
                    >
                      <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M12 9v2m0 4h.01M5.07 19h13.86a2 2 0 001.74-2.99L13.74 4a2 2 0 00-3.48 0L3.33 16.01A2 2 0 005.07 19z"
                      />
                    </svg>
                  </div>

                  <div>
                    <p class="text-sm font-semibold text-red-800 dark:text-red-300">
                      Unable to sign in
                    </p>
                    <p class="mt-0.5 text-sm leading-5 text-red-600 dark:text-red-400">
                      {{ error }}
                    </p>
                  </div>
                </div>
              </transition>

              <!-- Login button -->
              <button
                type="submit"
                :disabled="isLoading"
                class="group relative flex w-full items-center justify-center overflow-hidden rounded-2xl bg-gradient-to-r from-indigo-600 to-indigo-700 px-5 py-3.5 text-sm font-semibold text-white shadow-[0_10px_22px_-8px_rgba(67,56,202,0.55)] outline-none transition-all duration-200 hover:-translate-y-0.5 hover:from-indigo-700 hover:to-indigo-800 hover:shadow-lg focus-visible:ring-4 focus-visible:ring-indigo-500/25 disabled:cursor-not-allowed disabled:opacity-60 disabled:hover:translate-y-0"
              >
                <span
                  v-if="!isLoading"
                  class="flex items-center justify-center gap-2"
                >
                  Login to Tusome

                  <svg
                    class="h-4 w-4 transition-transform duration-300 group-hover:translate-x-1"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                  >
                    <path
                      stroke-linecap="round"
                      stroke-linejoin="round"
                      stroke-width="2"
                      d="M13 7l5 5m0 0l-5 5m5-5H6"
                    />
                  </svg>
                </span>

                <span
                  v-else
                  class="flex items-center justify-center gap-2.5"
                >
                  <svg
                    class="h-5 w-5 animate-spin"
                    fill="none"
                    viewBox="0 0 24 24"
                  >
                    <circle
                      class="opacity-25"
                      cx="12"
                      cy="12"
                      r="10"
                      stroke="currentColor"
                      stroke-width="4"
                    />

                    <path
                      class="opacity-90"
                      fill="currentColor"
                      d="M4 12a8 8 0 018-8V1C5.925 1 1 5.925 1 12h3zm2.2 5.6A7.96 7.96 0 014 12H1c0 3.04 1.13 5.82 3 7.94l2.2-2.34z"
                    />
                  </svg>

                  Signing you in...
                </span>
              </button>
            </form>

            <!-- No login yet - not at a school on Tusome: ask to learn on your own (/join) -->
            <router-link to="/join" class="mt-4 flex items-center justify-center gap-2 rounded-xl border border-indigo-200 px-4 py-3 text-sm font-semibold text-indigo-700 transition hover:bg-indigo-50 dark:border-indigo-800 dark:text-indigo-300 dark:hover:bg-indigo-900/20">
              No login yet? Ask to learn
            </router-link>

            <!-- Support message -->
            <div class="mt-7 border-t border-slate-100 pt-6 text-center dark:border-slate-700">
              <button
                type="button"
                class="mb-3 inline-flex items-center gap-2 rounded-xl border border-indigo-200 px-4 py-2 text-sm font-semibold text-indigo-700 transition hover:bg-indigo-50 dark:border-indigo-800 dark:text-indigo-300 dark:hover:bg-indigo-900/20"
                @click="showLoginHelp = true"
              >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M8 10h8M8 14h5m-9 6 1.5-4.5A8 8 0 1 1 8.5 19.4L4 20Z" />
                </svg>
                Can't sign in? Message the super admin
              </button>
              <p class="text-sm text-slate-500 dark:text-slate-400">
                Having trouble accessing your account?
                <a
                  :href="`mailto:${SUPPORT_EMAIL}`"
                  class="font-semibold text-indigo-600 transition hover:text-indigo-700 hover:underline dark:text-indigo-400 dark:hover:text-indigo-300"
                >
                  {{ SUPPORT_EMAIL }}
                </a>
              </p>
            </div>
          </div>

          <!-- Mobile footer -->
          <div
            class="mt-7 flex flex-col items-center justify-center gap-2 text-center text-xs text-slate-500 dark:text-slate-400 sm:flex-row sm:gap-4"
          >
            <span>© {{ currentYear }} Tusome</span>

            <span class="hidden h-1 w-1 rounded-full bg-slate-300 dark:bg-slate-600 sm:block"></span>

            <router-link
              to="/privacy"
              class="transition hover:text-slate-800 dark:hover:text-slate-200"
            >
              Privacy
            </router-link>

            <span class="hidden h-1 w-1 rounded-full bg-slate-300 dark:bg-slate-600 sm:block"></span>

            <router-link
              to="/terms"
              class="transition hover:text-slate-800 dark:hover:text-slate-200"
            >
              Terms
            </router-link>
          </div>
        </div>
      </section>
    </div>

    <!-- A message icon that is always there: reach the super admin without signing in -->
    <button
      type="button"
      class="fixed z-40 right-4 bottom-4 hidden h-12 w-12 items-center justify-center rounded-full bg-indigo-700 text-white shadow-lg shadow-indigo-900/30 transition-colors hover:bg-indigo-800 sm:flex"
      title="Message the super admin"
      aria-label="Message the super admin"
      @click="showLoginHelp = true"
    >
      <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8 10h8M8 14h5m-9 6 1.5-4.5A8 8 0 1 1 8.5 19.4L4 20Z" />
      </svg>
    </button>
    <LoginHelpDialog v-if="showLoginHelp" :login="form.identifier" @close="showLoginHelp = false" />
  </main>
</template>

<script setup lang="ts">
import Wordmark from '@/components/brand/Wordmark.vue'
import LoginHelpDialog from '@/components/auth/LoginHelpDialog.vue'
import { SUPPORT_EMAIL } from '@/data/site'
import axios from 'axios'
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../../stores/auth'

interface LoginResult {
  success: boolean
  message?: string
}

const router = useRouter()
const authStore = useAuthStore()

const identifierInput = ref<HTMLInputElement | null>(null)
const isLoading = ref(false)
const error = ref<string | null>(null)
const showPassword = ref(false)
const loginSlides = ref([
  '/images/login-school.jpg',
  '/images/login-students.webp',
  '/images/stmark-campus.webp'
])
const activeLoginSlide = ref(0)
const isLoginSlideRotationRunning = ref(false)
const prefersReducedMotion = ref(false)
let loginSlideTimer: number | undefined

// "Message the super admin" (LoginHelpDialog)
const showLoginHelp = ref(false)

const form = reactive({
  identifier: '',
  password: '',
  remember: false
})

/**
 * Learners sign in with their admission number, "25-17888": the dash is put in for them after the
 * first two digits, and a dash, space, underscore, slash or dot they type is left out, so
 * "25_17888", "25 17888" and "2517888" all become "25-17888". Only when the box starts with a
 * digit - names and emails are left as typed - and only before an "@school" part.
 */
function formatAdmission(value: string, deleting = false): string {
  const at = value.indexOf('@')
  const head = at === -1 ? value : value.slice(0, at)
  const tail = at === -1 ? '' : value.slice(at)
  if (!/^\d[\d\s_\-/.]*$/.test(head)) return value
  const digits = head.replace(/\D/g, '')
  if (digits.length > 2) return `${digits.slice(0, 2)}-${digits.slice(2)}` + tail
  // the dash drops in as soon as the first two digits are typed - but not while deleting, or
  // backspace could never get past it
  return digits.length === 2 && !tail && !deleting ? `${digits}-` : digits + tail
}
function onIdentifierInput(e: Event) {
  const el = e.target as HTMLInputElement
  const raw = el.value
  const next = formatAdmission(raw, (e as InputEvent).inputType?.startsWith('delete'))
  form.identifier = next
  if (next === raw) return
  // keep the cursor after the same digit it was after
  const caret = el.selectionStart ?? raw.length
  const digitsBefore = raw.slice(0, caret).replace(/\D/g, '').length
  let pos = 0
  for (let seen = 0; pos < next.length && seen < digitsBefore; pos++) if (/\d/.test(next[pos])) seen++
  // a dash that has just dropped in: the cursor goes after it
  if (next[pos] === '-' && !(e as InputEvent).inputType?.startsWith('delete')) pos++
  if (raw.includes('@') && caret > raw.indexOf('@')) pos = next.length - (raw.length - caret)
  el.value = next
  el.setSelectionRange(pos, pos)
}

const currentYear = computed(() => new Date().getFullYear())

function stopLoginSlideRotation(): void {
  if (loginSlideTimer !== undefined) {
    window.clearInterval(loginSlideTimer)
    loginSlideTimer = undefined
  }
  isLoginSlideRotationRunning.value = false
}

function startLoginSlideRotation(userInitiated = false): void {
  stopLoginSlideRotation()
  if ((prefersReducedMotion.value && !userInitiated) || loginSlides.value.length < 2) return

  loginSlideTimer = window.setInterval(() => {
    activeLoginSlide.value = (activeLoginSlide.value + 1) % loginSlides.value.length
  }, 6000)
  isLoginSlideRotationRunning.value = true
}

function showPreviousLoginSlide(): void {
  activeLoginSlide.value = (activeLoginSlide.value - 1 + loginSlides.value.length) % loginSlides.value.length
}

function showNextLoginSlide(): void {
  activeLoginSlide.value = (activeLoginSlide.value + 1) % loginSlides.value.length
}

function toggleLoginSlideRotation(): void {
  if (isLoginSlideRotationRunning.value) {
    stopLoginSlideRotation()
    return
  }
  startLoginSlideRotation(true)
}

onMounted(async () => {
  prefersReducedMotion.value = window.matchMedia('(prefers-reduced-motion: reduce)').matches
  startLoginSlideRotation()
  void axios.get('/api/login-slides').then((response) => {
    const slides = response.data?.data?.slides
    if (Array.isArray(slides)) {
      const paths = slides
        .map((slide: { image_path?: unknown }) => slide.image_path)
        .filter((path: unknown): path is string => typeof path === 'string' && path.startsWith('/'))
      if (paths.length) {
        loginSlides.value = paths
        activeLoginSlide.value = 0
        if (paths.length < 2) stopLoginSlideRotation()
      }
    }
  }).catch((loadError: unknown) => {
    console.error('Unable to load the login slideshow:', loadError)
  })
  await nextTick()
  identifierInput.value?.focus()
})

onBeforeUnmount(stopLoginSlideRotation)

async function handleLogin(): Promise<void> {
  
  if (isLoading.value) {
    return
  }

  error.value = null

  if (!form.identifier.trim()) {
    error.value = 'Please enter your username, email or Reg No.'
    identifierInput.value?.focus()
    return
  }

  if (!form.password) {
    error.value = 'Please enter your password.'
    return
  }


  isLoading.value = true

  try {
    const result = (await authStore.login({
      identifier: form.identifier.trim(),
      password: form.password,
      remember: form.remember
    })) as LoginResult & { user?: any }


    if (!result.success) {
      error.value =
        result.message ||
        'The username or password you entered is incorrect. Please try again.'
      return
    }

    // Pass user data directly from result to avoid timing issues with store
    redirectUserByRole(result.user)
  } catch (loginError) {
    console.error('Login error:', loginError)

    error.value =
      'We could not connect to the server. Please check your internet connection and try again.'
  } finally {
    isLoading.value = false
  }
}

function redirectUserByRole(userData: any): void {
  const role = String(userData?.role || '').toLowerCase()
  

  const roleRoutes: Record<string, string> = {
    student: '/student/dashboard',
    teacher: userData?.must_change_password ? '/teacher/change-password' : '/teacher/dashboard',
    hod: '/hod/dashboard',
    admin: '/admin/dashboard',
    super_admin: '/admin/dashboard',
    administrator: '/admin/dashboard'
  }

  const destination = roleRoutes[role]

  if (destination) {
    router.replace(destination)
    return
  }

  console.error('Unrecognised role:', role, 'Available routes:', Object.keys(roleRoutes))
  error.value =
    `Your account does not have a recognised role (${role}). Please contact the administrator.`
}
</script>

<style scoped>
.login-hero-image {
  opacity: 0;
  transition: opacity 900ms ease-in-out;
}

.login-hero-image.is-active {
  opacity: 1;
}

.login-orb {
  position: absolute;
  z-index: 0;
  pointer-events: none;
  border-radius: 42% 58% 64% 36% / 43% 38% 62% 57%;
  filter: blur(2px);
  opacity: 0.78;
  will-change: transform, border-radius;
  animation: liquid-drift 16s ease-in-out infinite alternate;
}

.login-orb-one {
  top: 3%;
  right: -11rem;
  width: min(35rem, 82vw);
  aspect-ratio: 1;
  border-radius: 50%;
  background: linear-gradient(145deg, #f8f2e9, #e8ddce);
  box-shadow: 22px 24px 54px rgba(111, 85, 59, 0.14), -18px -18px 48px rgba(255, 255, 255, 0.8);
  filter: none;
  opacity: 0.95;
  animation: orb-float 18s ease-in-out infinite alternate;
}

.login-orb-two {
  bottom: -7rem;
  left: -9rem;
  width: min(30rem, 78vw);
  aspect-ratio: 1;
  background: radial-gradient(circle at 55% 43%, rgba(95, 128, 216, 0.35), rgba(95, 128, 216, 0.07) 67%, transparent 72%);
  animation-delay: -6s;
}

.login-orb-three {
  top: 42%;
  left: 36%;
  width: min(19rem, 54vw);
  aspect-ratio: 1;
  background: radial-gradient(circle at 48% 48%, rgba(251, 191, 36, 0.28), rgba(251, 191, 36, 0.06) 66%, transparent 72%);
  animation-delay: -11s;
}

.login-glass-card {
  background-image: linear-gradient(145deg, rgba(255, 255, 255, 0.74), rgba(250, 245, 237, 0.66) 52%, rgba(255, 255, 255, 0.58));
  -webkit-backdrop-filter: blur(24px) saturate(135%);
  backdrop-filter: blur(24px) saturate(135%);
}

:global(html.dark) .login-glass-card {
  background-image: linear-gradient(140deg, rgba(30, 41, 59, 0.76), rgba(15, 23, 42, 0.58) 52%, rgba(30, 41, 59, 0.68));
}

:global(html.dark) .login-orb-one {
  background: linear-gradient(145deg, #253148, #111827);
  box-shadow: 22px 24px 54px rgba(0, 0, 0, 0.32), -18px -18px 48px rgba(255, 255, 255, 0.035);
}

.login-field {
  background: rgba(239, 231, 220, 0.82);
  box-shadow: inset 5px 5px 12px rgba(119, 91, 65, 0.16), inset -5px -5px 12px rgba(255, 255, 255, 0.9);
}

.login-field:focus-within {
  box-shadow: inset 3px 3px 8px rgba(119, 91, 65, 0.12), inset -3px -3px 8px rgba(255, 255, 255, 0.8);
}

:global(html.dark) .login-field {
  background: rgba(15, 23, 42, 0.72);
  box-shadow: inset 4px 4px 10px rgba(0, 0, 0, 0.32), inset -3px -3px 9px rgba(255, 255, 255, 0.045);
}

@supports not ((backdrop-filter: blur(1px)) or (-webkit-backdrop-filter: blur(1px))) {
  .login-glass-card {
    background-color: rgba(255, 255, 255, 0.96);
  }

  :global(html.dark) .login-glass-card {
    background-color: rgba(15, 23, 42, 0.96);
  }
}

@keyframes orb-float {
  from {
    transform: translate3d(0, -1%, 0);
  }

  to {
    transform: translate3d(-2%, 3%, 0);
  }
}

@keyframes liquid-drift {
  0% {
    transform: translate3d(-1.5%, -2%, 0) rotate(-8deg) scale(0.96);
    border-radius: 42% 58% 64% 36% / 43% 38% 62% 57%;
  }

  100% {
    transform: translate3d(2%, 2.5%, 0) rotate(9deg) scale(1.05);
    border-radius: 58% 42% 38% 62% / 55% 63% 37% 45%;
  }
}

@keyframes card-in {
  from {
    opacity: 0;
    transform: translateY(26px) scale(0.985);
  }

  to {
    opacity: 1;
    transform: translateY(0) scale(1);
  }
}

.animate-card-in {
  animation: card-in 0.75s ease-out both;
}

.alert-enter-active,
.alert-leave-active {
  transition:
    opacity 0.25s ease,
    transform 0.25s ease,
    max-height 0.25s ease;
}

.alert-enter-from,
.alert-leave-to {
  max-height: 0;
  opacity: 0;
  transform: translateY(-8px);
}

.alert-enter-to,
.alert-leave-from {
  max-height: 150px;
  opacity: 1;
  transform: translateY(0);
}

@media (prefers-reduced-motion: reduce) {
  .animate-card-in,
  .login-orb,
  .login-hero-image {
    animation: none;
    transition: none;
  }

  *,
  *::before,
  *::after {
    scroll-behavior: auto !important;
    transition-duration: 0.01ms !important;
    animation-duration: 0.01ms !important;
    animation-iteration-count: 1 !important;
  }
}
</style>