import { ref } from 'vue'
import axios from 'axios'

// Whether "Stream chats" shows in a teacher's menu: only a class teacher (classes.class_teacher_id)
// has it, for their own stream(s). The server checks this again on every request.
const allowed = ref(false)
let askedFor = ''

export function useClassTeacherAccess() {
  const check = (role: string | null | undefined, userId: number | string | null | undefined) => {
    const who = role === 'teacher' && userId ? `teacher:${userId}` : ''
    if (who === askedFor) return
    askedFor = who
    allowed.value = false
    if (!who) return
    axios.get('/api/teacher/chat/streams')
      .then(res => { if (askedFor === who) allowed.value = (res.data?.data?.streams || []).length > 0 })
      .catch(() => { if (askedFor === who) askedFor = '' })
  }
  return { allowed, check }
}
