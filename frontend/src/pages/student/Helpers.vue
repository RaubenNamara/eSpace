<template>
  <!-- Students helping students: ask for help, or offer it in a subject you do well in -->
  <div class="w-full">
    <PageHeader title="Helpers" description="Stuck? A classmate who does well in the subject can explain it. Good at something? Help somebody." icon="users" accent="indigo">
      <template v-if="d?.allowed" #actions><button v-if="!asking" type="button" class="hp-do" @click="asking = true">Ask for help</button></template>
    </PageHeader>

    <Skeleton v-if="loading" variant="list" :count="3" />
    <EmptyState v-else-if="!d" icon="warning" tone="amber" title="This page could not load" message="Check your internet and try again."><button type="button" class="hp-do" @click="load">Try again</button></EmptyState>
    <EmptyState v-else-if="!d.allowed" icon="users" title="Helpers are off for your account" message="Helping happens in Chats, and chats with classmates are turned off for you. Ask your teacher instead." />

    <ReviseLayout v-else>
      <section v-if="asking" class="sd-card">
        <header class="sd-card-head"><span class="sd-card-icon"><AppIcon name="hand" class="w-4 h-4" /></span><h2 class="sd-card-title">Ask for help</h2></header>
        <form class="p-4 space-y-3" @submit.prevent="ask">
          <label class="block"><span class="hp-label">Subject</span><select v-model.number="f.subject_id" required class="hp-in"><option :value="0" disabled>Choose a subject</option><option v-for="s in d.subjects" :key="s.id" :value="s.id">{{ s.name }}</option></select></label>
          <label class="block"><span class="hp-label">What are you stuck on?</span><input v-model="f.topic" required minlength="3" maxlength="200" class="hp-in" placeholder="For example: how to find the centre of gravity"></label>
          <p class="text-sm text-gray-600 dark:text-gray-300">Classmates see the question, not your name. The one who agrees to help will see your name, and you talk in Chats.</p>
          <div class="flex justify-end gap-2"><button type="button" class="px-4 py-2 text-sm font-semibold text-gray-700 dark:text-gray-200" @click="asking = false">Cancel</button><button type="submit" class="hp-do" :disabled="busy">Ask</button></div>
        </form>
      </section>

      <section v-if="d.mine.length || d.helping.length" class="sd-card">
        <header class="sd-card-head"><span class="sd-card-icon"><AppIcon name="chat" class="w-4 h-4" /></span><h2 class="sd-card-title">Happening now</h2></header>
        <ul class="px-4 divide-y divide-gray-100 dark:divide-gray-700/60">
          <li v-for="r in [...d.mine, ...d.helping]" :key="r.id" class="py-3">
            <p class="font-bold text-[#061a55] dark:text-white break-words">{{ r.topic }}</p>
            <p class="text-sm text-gray-600 dark:text-gray-300">{{ r.subject }} · {{ line(r) }}</p>
            <div v-if="r.status !== 'helped'" class="mt-2.5 flex flex-wrap gap-2">
              <button v-if="r.status === 'accepted'" type="button" class="hp-do" :disabled="busy" @click="chat(r.id)">Open the chat</button>
              <button v-if="r.mine && r.status === 'accepted'" type="button" class="px-4 py-2 rounded-xl text-sm font-semibold border border-emerald-600 text-emerald-700 dark:text-emerald-300" :disabled="busy" @click="act(r.id, 'helped', 'Your helper has been thanked')">I understand it now</button>
              <button type="button" class="hp-quiet" :disabled="busy" @click="act(r.id, 'close', r.mine ? 'Closed' : 'Somebody else can take it now')">{{ r.mine ? 'Close it' : 'I cannot help after all' }}</button>
            </div>
          </li>
        </ul>
      </section>

        <section class="sd-card">
          <header class="sd-card-head"><span class="sd-card-icon"><AppIcon name="hand" class="w-4 h-4" /></span><h2 class="sd-card-title">Classmates who are stuck</h2></header>
          <EmptyState v-if="!d.asking.length" :card="false" icon="hand" title="No questions to show" :message="nobody" />
          <ul v-else class="px-4 divide-y divide-gray-100 dark:divide-gray-700/60">
            <li v-for="r in d.asking" :key="r.id" class="py-3 flex items-center gap-3"><div class="min-w-0 flex-1"><p class="font-bold text-[#061a55] dark:text-white break-words">{{ r.topic }}</p><p class="text-sm text-gray-600 dark:text-gray-300">{{ r.subject }}</p></div><button type="button" class="hp-do flex-shrink-0" :disabled="busy" @click="accept(r.id)">I will help</button></li>
          </ul>
        </section>

        <template #side>
        <section class="sd-card">
          <header class="sd-card-head"><span class="sd-card-icon"><AppIcon name="medal" class="w-4 h-4" /></span><h2 class="sd-card-title">What you can help in</h2></header>
          <ul v-if="d.can_help.length" class="px-4 divide-y divide-gray-100 dark:divide-gray-700/60">
            <li v-for="s in d.can_help" :key="s.id" class="py-3 flex items-center gap-3">
              <div class="min-w-0 flex-1"><p class="font-bold text-[#061a55] dark:text-white">{{ s.name }}</p><p class="text-sm text-gray-600 dark:text-gray-300">Your average is {{ s.average }}%</p></div>
              <button type="button" role="switch" :aria-checked="s.on" :aria-label="`Help in ${s.name}`" class="relative h-7 w-12 flex-shrink-0 rounded-full transition-colors" :class="s.on ? 'bg-indigo-600' : 'bg-gray-300 dark:bg-gray-600'" :disabled="busy" @click="offer(s)"><span class="absolute left-0.5 top-0.5 h-6 w-6 rounded-full bg-white transition-transform" :class="s.on ? 'translate-x-5' : ''"></span></button>
            </li>
          </ul>
          <p v-else class="p-4 text-[0.95rem] text-gray-600 dark:text-gray-300">Subjects where your marked work averages {{ d.from }}% or more show here.</p>
          <p class="px-4 py-3 border-t border-gray-100 dark:border-gray-700/60 text-sm text-gray-700 dark:text-gray-200"><b class="text-[#061a55] dark:text-white">{{ d.helped }}</b> {{ d.helped === 1 ? 'time' : 'times' }} you helped. {{ next }}</p>
        </section>
        </template>
    </ReviseLayout>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import axios from 'axios'
import PageHeader from '@/components/ui/PageHeader.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import Skeleton from '@/components/ui/Skeleton.vue'
import AppIcon from '@/components/common/AppIcon.vue'
import ReviseLayout from '@/components/revise/ReviseLayout.vue'
import { useToastStore } from '@/stores/toast'

interface Row { id: number; topic: string; subject: string; status: 'open' | 'accepted' | 'helped'; with: string | null; mine: boolean }
interface Data { allowed: boolean; from: number; can_help: { id: number; name: string; average: number; on: boolean }[]; asking: { id: number; topic: string; subject: string }[]; mine: Row[]; helping: Row[]; helped: number; subjects: { id: number; name: string }[] }

const router = useRouter()
const toast = useToastStore()
const d = ref<Data | null>(null)
const loading = ref(true)
const busy = ref(false)
const asking = ref(false)
const f = reactive({ subject_id: 0, topic: '' })
const offering = computed(() => d.value?.can_help.some(s => s.on))
const nobody = computed(() => offering ? 'Nobody in your class is asking right now. You will be told when somebody does.' : d.value?.can_help.length ? 'Turn on a subject you can help in, and the questions of your class show here.' : `You can help in a subject once your average in it is ${d.value?.from}% or more.`)
const next = computed(() => { const n = [1, 5, 15].find(b => b > (d.value?.helped ?? 0)); return n ? `A badge comes at ${n}.` : 'You have every helper badge!' })
const line = (r: Row) => r.status === 'open' ? 'waiting for a classmate' : r.status === 'helped' ? (r.mine ? `${r.with} helped you` : `you helped ${r.with}`) : r.mine ? `${r.with} is helping you` : `you are helping ${r.with}`

const load = async () => { try { d.value = (await axios.get('/api/student/helpers')).data.data } catch { d.value = null } finally { loading.value = false } }
const go = async (fn: () => Promise<any>, said = '') => {
  busy.value = true
  try { const r = await fn(); if (said) toast.success(said); await load(); return r.data.data } catch (err: any) { toast.error(err.response?.data?.message || 'Could not do that. Try again.'); await load() } finally { busy.value = false }
}
const act = (id: number, what: string, said: string) => go(() => axios.post(`/api/student/helpers/requests/${id}/${what}`), said)
const toChat = (r?: { conversation_id: number }) => { if (r) router.push({ path: '/student/chat', query: { conversation: String(r.conversation_id) } }) }
const chat = async (id: number) => toChat(await go(() => axios.post(`/api/student/helpers/requests/${id}/chat`)))
const accept = async (id: number) => toChat(await go(() => axios.post(`/api/student/helpers/requests/${id}/accept`), 'Thank you! Say hello and ask what is hard.'))
const offer = (s: Data['can_help'][number]) => go(() => axios.put(`/api/student/helpers/subjects/${s.id}`, { on: !s.on }), s.on ? `You no longer help in ${s.name}` : `You will be told when a classmate is stuck in ${s.name}`)
const ask = async () => {
  const r = await go(() => axios.post('/api/student/helpers/requests', f))
  if (!r) return
  asking.value = false
  f.topic = ''
  toast.success(r.helpers ? `${r.helpers} ${r.helpers === 1 ? 'classmate has' : 'classmates have'} been told` : 'Asked. Nobody helps in this subject yet, so ask your teacher too.')
}
onMounted(load)
</script>

<style scoped>
.hp-do { @apply px-4 py-2 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50; }
.hp-quiet { @apply px-4 py-2 rounded-xl text-sm font-semibold border border-gray-300 dark:border-gray-600 text-gray-800 dark:text-gray-100 disabled:opacity-50; }
.hp-label { @apply block mb-1.5 text-sm font-semibold text-gray-800 dark:text-gray-100; }
.hp-in { @apply w-full px-3 py-2.5 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-[0.95rem] text-gray-900 dark:text-white; }
</style>
