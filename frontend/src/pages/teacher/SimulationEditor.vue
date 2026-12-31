<template>
  <div class="sim-ed" :class="{ 'is-dark': isDark }">
    <!-- top bar -->
    <header class="sim-ed__top">
      <button type="button" class="sim-ed__icon" title="Back to the Simulation Studio" @click="router.push(simHome())">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" /></svg>
      </button>
      <span class="sim-ed__logo" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="2.5" y="4" width="19" height="13" rx="2.5" /><path d="M12 4v4" /><path d="M12 8l3.5 4.5" /><circle cx="15.8" cy="13" r="1.8" fill="currentColor" /><path d="M8 20.5h8" /></svg>
      </span>
      <div class="min-w-0 flex flex-col">
        <input v-if="canEdit" v-model="meta.title" class="sim-ed__title" maxlength="160" aria-label="Name" @change="metaDirty = true; dirty = true" />
        <span v-else class="sim-ed__title">{{ meta.title }}</span>
        <span class="sim-ed__status">
          <span class="sim-ed__pill">{{ subjectName }}</span>
          <span v-if="meta.version_number" class="sim-ed__pill sim-ed__pill--ok" :title="hasUnpublished ? 'Students see the published version; your newer changes are not published yet' : 'Students see this version'">v{{ meta.version_number }} published<template v-if="hasUnpublished"> · newer changes</template></span>
          <span v-else class="sim-ed__pill sim-ed__pill--draft">Draft</span>
          <span class="sim-ed__saved" :class="{ 'is-dirty': dirty, 'is-saving': saving }"><i></i>{{ saving ? 'Saving...' : dirty ? 'Not saved' : 'Saved' }}</span>
        </span>
      </div>
      <span class="flex-1"></span>
      <template v-if="canEdit && !preview">
        <div class="sim-ed__group" role="toolbar" aria-label="Tools">
          <button v-for="t in TOOLS" :key="t.key" type="button" class="sim-ed__tool" :class="{ on: tool === t.key }" :title="t.title" @click="tool = t.key">
            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path :d="t.icon" /></svg>
            <span class="hidden 2xl:inline">{{ t.label }}</span>
          </button>
          <button type="button" class="sim-ed__tool" :class="{ on: snap }" title="Snap to the grid" @click="snap = !snap">
            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16v16H4zM4 10h16M4 16h16M10 4v16M16 4v16" /></svg>
          </button>
        </div>
        <div class="sim-ed__group">
          <button type="button" class="sim-ed__tool" title="Undo (Ctrl+Z)" :disabled="!past.length" @click="undo">
            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M9 14L4 9l5-5" /><path d="M4 9h10a6 6 0 010 12h-3" /></svg>
          </button>
          <button type="button" class="sim-ed__tool" title="Redo (Ctrl+Y)" :disabled="!future.length" @click="redo">
            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M15 14l5-5-5-5" /><path d="M20 9H10a6 6 0 000 12h3" /></svg>
          </button>
        </div>
      </template>
      <div class="sim-ed__group">
        <button v-if="canEdit" type="button" class="sim-ed__tool" :class="{ on: guideOpen }" title="The steps, ticked off as you go" @click="toggleGuide">
          <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3 8-8" /><path d="M20 12v7a2 2 0 01-2 2H6a2 2 0 01-2-2V5a2 2 0 012-2h9" /></svg>
          <span class="hidden lg:inline">Guide</span>
        </button>
        <button type="button" class="sim-ed__tool" title="Keyboard shortcuts (?)" @click="keysOpen = true">
          <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="2" y="6" width="20" height="12" rx="2" /><path d="M6 10h.01M10 10h.01M14 10h.01M18 10h.01M7 14h10" /></svg>
        </button>
        <button type="button" class="sim-ed__tool" :title="isDark ? 'Light look' : 'Dark look'" @click="theme.setTheme(!isDark)">
          <svg v-if="isDark" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="4" /><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" /></svg>
          <svg v-else class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z" /></svg>
        </button>
      </div>
      <div class="sim-ed__group">
        <button v-if="!loading && !loadError" type="button" class="sim-ed__btn sim-ed__btn--play" title="Play it the way a student does on an eNote page (P)" @click="togglePreview">
          <svg viewBox="0 0 20 20" width="13" height="13" aria-hidden="true"><path d="M6 4l10 6-10 6z" fill="currentColor" /></svg>
          Play as student
        </button>
        <template v-if="canEdit">
          <button type="button" class="sim-ed__btn" title="Go back to what was last saved" :disabled="!dirty" @click="resetToSaved">Reset</button>
          <button type="button" class="sim-ed__btn" title="Settings, versions and where it is used" @click="settingsOpen = true">Settings</button>
          <button type="button" class="sim-ed__btn" title="Save a copy under another name" @click="saveAs">Save as</button>
          <button type="button" class="sim-ed__btn sim-ed__btn--save" :disabled="saving || !dirty" title="Save (Ctrl+S)" @click="save()">
            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21H5a2 2 0 01-2-2V5a2 2 0 012-2h11l5 5v11a2 2 0 01-2 2z" /><path d="M17 21v-8H7v8M7 3v5h8" /></svg>Save
          </button>
          <button type="button" class="sim-ed__btn sim-ed__btn--pub" :disabled="saving" @click="openPublish">
            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 2L11 13" /><path d="M22 2l-7 20-4-9-9-4 20-7z" /></svg>Publish
          </button>
        </template>
        <template v-else>
          <button type="button" class="sim-ed__btn sim-ed__btn--pub" @click="copyToMine">Copy to my simulations</button>
        </template>
      </div>
    </header>

    <!-- the simulation as a student meets it -->
    <SimStudentView
      v-if="preview && previewDoc"
      :doc="previewDoc"
      :title="meta.title"
      :subject="subjectName"
      :note="playNote"
      close-label="Back to editing"
      @close="togglePreview"
    />

    <div v-if="loading" class="flex-1 flex items-center justify-center text-gray-500">Loading the simulation...</div>
    <div v-else-if="loadError" class="flex-1 flex items-center justify-center text-red-600">{{ loadError }}</div>

    <!-- a colleague's: to use, not to change -->
    <div v-else-if="!canEdit" class="flex-1 p-4">
      <p class="text-sm text-gray-600 dark:text-gray-300 mb-2">Shared by a colleague. You can use it on your eNote pages (Insert Simulation in the eNote builder), or copy it to make your own changes.</p>
      <div class="h-[calc(100%-2rem)]"><SimPlayer :doc="docRaw()" :title="meta.title" always-run /></div>
    </div>

    <div v-else class="sim-ed__body">
      <!-- library / layers -->
      <aside v-show="!preview" class="sim-ed__left">
        <div class="sim-ed__tabs">
          <button type="button" :class="{ on: leftTab === 'library' }" @click="leftTab = 'library'">Parts</button>
          <button type="button" :class="{ on: leftTab === 'templates' }" @click="leftTab = 'templates'">Templates</button>
          <button type="button" :class="{ on: leftTab === 'layers' }" @click="leftTab = 'layers'">Layers <small>{{ doc.objects.length }}</small></button>
        </div>
        <div v-if="leftTab === 'templates'" class="sim-ed__scroll">
          <p class="sim-ed__lefttip">A finished simulation to change as you like. It replaces what is on the stage (Undo brings it back).</p>
          <button v-for="t in templateList" :key="t.key" type="button" class="sim-ed__tpl" :title="t.description" @click="applyTemplate(t)">
            <img :src="thumbOf(t)" alt="" loading="lazy" />
            <span><b>{{ t.title }}</b><small>{{ subjectLabel(t.subject) }}<template v-if="t.topic"> · {{ t.topic }}</template></small></span>
          </button>
        </div>
        <div v-else-if="leftTab === 'library'" class="sim-ed__scroll">
          <label class="sim-ed__searchwrap">
            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="M21 21l-4.3-4.3" /></svg>
            <input v-model="libSearch" type="search" placeholder="Find a part..." class="sim-ed__search" aria-label="Find a part" />
          </label>
          <p v-if="!libSearch" class="sim-ed__lefttip">Click a part to add it, or drag it onto the stage.</p>
          <div v-if="recentParts.length && !libSearch" class="sim-ed__cat">
            <div class="sim-ed__cathead"><span>Recently used</span></div>
            <div class="sim-ed__items">
              <button v-for="c in recentParts" :key="c.type" type="button" class="sim-ed__item" draggable="true" :title="`${c.label}: drag onto the stage, or click to add it`" @dragstart="onLibDrag($event, c.type)" @click="addAtCentre(c.type)">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path :d="c.icon" /></svg>
                <span>{{ c.label }}</span>
              </button>
            </div>
          </div>
          <div v-for="cat in libCats" :key="cat.key" class="sim-ed__cat" :style="{ '--cat': catColor(cat.key) }">
            <button type="button" class="sim-ed__cathead" @click="toggleCat(cat.key)">
              <i class="sim-ed__catdot"></i><span>{{ cat.label }}</span><small>{{ cat.items.length }}</small>
              <svg class="w-3.5 h-3.5 ml-auto transition" :class="{ 'rotate-180': openCats.has(cat.key) || libSearch }" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M6 9l6 6 6-6" /></svg>
            </button>
            <div v-if="openCats.has(cat.key) || libSearch" class="sim-ed__items">
              <button
                v-for="c in cat.items"
                :key="c.type"
                type="button"
                class="sim-ed__item"
                draggable="true"
                :title="`${c.label}: drag onto the stage, or click to add it in the middle`"
                @dragstart="onLibDrag($event, c.type)"
                @click="addAtCentre(c.type)"
              >
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path :d="c.icon" /></svg>
                <span>{{ c.label }}</span>
              </button>
            </div>
          </div>
        </div>
        <div v-else class="sim-ed__scroll">
          <p v-if="!doc.objects.length" class="text-xs text-gray-500 p-2">Nothing on the stage yet.</p>
          <div
            v-for="o in layersTopFirst"
            :key="o.id"
            class="sim-ed__layer"
            :class="{ on: selected.includes(o.id) }"
            @click="selectFromList(o.id, $event)"
          >
            <span class="truncate flex-1"><b>{{ o.name }}</b> <small>{{ labelOf(o.type) }}</small></span>
            <button type="button" :title="o.visible ? 'Hide' : 'Show'" @click.stop="o.visible = !o.visible; commit()">{{ o.visible ? '👁' : '◌' }}</button>
            <button type="button" :title="o.locked ? 'Unlock' : 'Lock'" @click.stop="o.locked = !o.locked; commit()">{{ o.locked ? '🔒' : '🔓' }}</button>
          </div>
        </div>
      </aside>

      <!-- stage -->
      <main class="sim-ed__centre">
        <SimCanvas
          v-if="!preview && engine"
          ref="canvasRef"
          :engine="engine"
          :doc="doc"
          v-model:selected="selected"
          :tool="tool"
          :snap="snap"
          @commit="commit"
          @drop="v => addObject(v.type, v.x, v.y)"
          @wire="addWire"
          @tool="tool = $event"
          @key="onCanvasKey"
          @grab="onGrab"
        />

        <!-- the stage runs while you work: stop it to set up the start, run it to watch -->
        <div v-if="!preview && engine && doc.objects.length" class="sim-ed__run" :class="{ 'is-on': running && enginePlaying }">
          <template v-if="running && enginePlaying">
            <span class="sim-ed__rundot" aria-hidden="true"></span>
            <span class="sim-ed__runtext">Running</span>
            <button type="button" title="Stop and go back to the start, to change things" @click="stopRun">
              <svg viewBox="0 0 20 20" width="12" height="12" aria-hidden="true"><rect x="4" y="4" width="12" height="12" rx="2" fill="currentColor" /></svg>Stop
            </button>
          </template>
          <template v-else>
            <span class="sim-ed__runtext">{{ running ? 'Finished' : 'Stopped: this is the start' }}</span>
            <button type="button" class="is-go" title="Run it here on the stage" @click="startRun">
              <svg viewBox="0 0 20 20" width="12" height="12" aria-hidden="true"><path d="M6 4l10 6-10 6z" fill="currentColor" /></svg>{{ running ? 'Run again' : 'Run' }}
            </button>
          </template>
        </div>

        <!-- an empty stage: how to begin -->
        <div v-if="!preview && engine && !doc.objects.length && !startHidden" class="sim-ed__start">
          <div class="sim-ed__startcard">
            <h2>How do you want to start?</h2>
            <p>Pick a ready-made simulation and change it, or build your own from parts.</p>
            <div class="sim-ed__startgrid">
              <button v-for="t in templateList.slice(0, 4)" :key="t.key" type="button" class="sim-ed__tpl sim-ed__tpl--big" @click="applyTemplate(t)">
                <img :src="thumbOf(t)" alt="" />
                <span><b>{{ t.title }}</b><small>{{ subjectLabel(t.subject) }}<template v-if="t.topic"> · {{ t.topic }}</template></small></span>
              </button>
            </div>
            <div class="sim-ed__startbtns">
              <button type="button" class="sim-ed__btn" @click="leftTab = 'templates'; startHidden = true">See all templates</button>
              <button type="button" class="sim-ed__btn sim-ed__btn--save" @click="leftTab = 'library'; startHidden = true">Start with an empty stage</button>
            </div>
          </div>
        </div>

        <!-- the steps, ticked off as they are done -->
        <div v-if="guideOpen && !preview && engine" class="sim-ed__guide">
          <div class="sim-ed__guidehead">
            <b>Steps</b><small>{{ stepsDone }} of {{ steps.length }} done</small>
            <button type="button" class="sim-ed__guidemore" @click="guideAll = !guideAll">{{ guideAll ? 'Less' : 'All steps' }}</button>
            <button type="button" class="sim-ed__icon" aria-label="Hide the steps" title="Hide (the Guide button brings them back)" @click="toggleGuide">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18" /></svg>
            </button>
          </div>
          <ol>
            <li v-for="(st, i) in steps" v-show="guideAll || i === nextStep" :key="st.key" :class="{ done: st.done, next: !st.done && i === nextStep }">
              <span class="sim-ed__tick">{{ st.done ? '✓' : i + 1 }}</span>
              <span class="flex-1"><b>{{ st.title }}</b><small>{{ st.tip }}</small></span>
              <button v-if="!st.done && st.go" type="button" class="sim-ed__go" @click="st.go()">{{ st.goLabel }}</button>
            </li>
          </ol>
          <p v-if="nextStep < 0 && !guideAll" class="sim-ed__guidedone">All done. Students can use it on the eNote page.</p>
        </div>
      </main>

      <!-- properties / behaviour -->
      <aside v-show="!preview" class="sim-ed__right">
        <div class="sim-ed__tabs">
          <button type="button" :class="{ on: rightTab === 'props' }" @click="rightTab = 'props'">Properties</button>
          <button type="button" :class="{ on: rightTab === 'behaviour' }" @click="rightTab = 'behaviour'">Behaviour</button>
        </div>
        <div class="sim-ed__scroll p-3">
          <SimInspector v-if="rightTab === 'props' && engine" :doc="doc" :selected="selected" :engine="engine" :names="formulaNames" :tick="tick" @commit="commit" @action="onAction" />
          <SimBehaviour v-else-if="engine" :doc="doc" :engine="engine" :names="formulaNames" :tick="tick" @commit="commit" />
        </div>
      </aside>
    </div>

    <!-- Publish -->
    <div v-if="publishOpen" class="fixed inset-0 z-[70] flex items-center justify-center bg-black/50 p-4" @click.self="publishOpen = false">
      <div class="bg-white dark:bg-gray-800 rounded-xl shadow-2xl w-full max-w-lg p-5 space-y-3">
        <template v-if="!published">
          <h2 class="text-lg font-bold text-gray-900 dark:text-white">Publish {{ meta.version_number ? `version ${meta.version_number + 1}` : 'version 1' }}</h2>
          <p class="text-sm text-gray-600 dark:text-gray-300">Students see published versions only. <template v-if="meta.version_number">Pages already showing version {{ meta.version_number }} keep it until you move them to the new one.</template></p>
          <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300">What changed (optional)
            <input v-model="publishNotes" maxlength="500" class="mt-1 w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white" placeholder="e.g. Added a gravity slider" />
          </label>
          <p v-if="formulaProblems.length" class="text-sm text-amber-700 dark:text-amber-400">{{ formulaProblems.length }} formula{{ formulaProblems.length === 1 ? ' has' : 's have' }} a mistake ({{ formulaProblems.slice(0, 3).join('; ') }}). Those values will show as "-".</p>
          <p v-if="publishError" class="text-sm text-red-600">{{ publishError }}</p>
          <div class="flex justify-end gap-2">
            <button type="button" class="px-3 py-2 text-sm font-semibold rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200" @click="publishOpen = false">Cancel</button>
            <button type="button" class="px-4 py-2 text-sm font-bold rounded-lg bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="publishing" @click="publish">{{ publishing ? 'Publishing...' : 'Publish' }}</button>
          </div>
        </template>
        <template v-else>
          <h2 class="text-lg font-bold text-gray-900 dark:text-white">Version {{ published.version_number }} is published</h2>
          <div v-if="olderPlacements.length" class="rounded-lg bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 p-3 text-sm space-y-2">
            <p class="text-amber-900 dark:text-amber-200">{{ olderPlacements.length }} page{{ olderPlacements.length === 1 ? ' still shows' : 's still show' }} an older version:</p>
            <ul class="text-xs text-amber-900 dark:text-amber-200 list-disc pl-5">
              <li v-for="p in olderPlacements.slice(0, 6)" :key="p.id">Page {{ p.page_number }} of "{{ p.topic_title }}" (version {{ p.version_number }})</li>
            </ul>
            <button type="button" class="px-3 py-1.5 text-sm font-bold rounded-lg bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="updatingVersions" @click="updateOlder">Show version {{ published.version_number }} on {{ olderPlacements.length === 1 ? 'that page' : 'all of them' }}</button>
          </div>
          <p class="text-sm text-gray-600 dark:text-gray-300">Put it on an eNote page: here with Add to eNote, or from the eNote builder with Insert Simulation (Sim on the page bar).</p>
          <div class="flex justify-end gap-2">
            <button type="button" class="px-3 py-2 text-sm font-semibold rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200" @click="publishOpen = false">Done</button>
            <button type="button" class="px-4 py-2 text-sm font-bold rounded-lg bg-indigo-600 text-white hover:bg-indigo-700" @click="publishOpen = false; addToOpen = true">Add to eNote</button>
          </div>
        </template>
      </div>
    </div>

    <!-- Settings: details, sharing, versions, where it is used -->
    <div v-if="settingsOpen" class="fixed inset-0 z-[70] flex items-center justify-center bg-black/50 p-4" @click.self="settingsOpen = false">
      <div class="bg-white dark:bg-gray-800 rounded-xl shadow-2xl w-full max-w-2xl max-h-[88vh] flex flex-col">
        <div class="flex items-center justify-between px-5 py-3 border-b border-gray-200 dark:border-gray-700">
          <h2 class="text-base font-bold text-gray-900 dark:text-white">Simulation settings</h2>
          <button type="button" class="p-1.5 rounded-lg text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-700" aria-label="Close" @click="settingsOpen = false">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18" /></svg>
          </button>
        </div>
        <div class="flex-1 overflow-y-auto px-5 py-4 space-y-5 text-sm">
          <section class="space-y-2">
            <label class="block font-semibold text-gray-700 dark:text-gray-300">Name
              <input v-model="meta.title" maxlength="160" class="mt-1 w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white" @change="metaDirty = true; dirty = true" />
            </label>
            <label v-if="deptSubjects.length > 1" class="block font-semibold text-gray-700 dark:text-gray-300">Subject
              <select v-model.number="meta.subject_id" class="mt-1 w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white" @change="metaDirty = true; dirty = true">
                <option v-for="s in deptSubjects" :key="s.id" :value="s.id">{{ s.name }}{{ isAdmin && s.department_name && s.department_name !== s.name ? ` (${s.department_name})` : '' }}</option>
              </select>
            </label>
            <label class="block font-semibold text-gray-700 dark:text-gray-300">What students do with it
              <textarea v-model="meta.description" rows="2" maxlength="1000" class="mt-1 w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white" @change="metaDirty = true; dirty = true"></textarea>
            </label>
            <p v-if="isAdmin" class="text-gray-600 dark:text-gray-400">A school simulation: the teachers of its subject's department can put it on their eNote pages (once published).</p>
            <label v-else class="inline-flex items-center gap-2 font-semibold text-gray-700 dark:text-gray-300">
              <input type="checkbox" :checked="meta.visibility === 'department'" class="rounded" @change="meta.visibility = ($event.target as HTMLInputElement).checked ? 'department' : 'private'; metaDirty = true; dirty = true" />
              Share with my department (colleagues can put its published version on their pages, or copy it)
            </label>
          </section>

          <section>
            <h3 class="font-bold text-gray-900 dark:text-white mb-2">Versions</h3>
            <p v-if="!versions.length" class="text-gray-500 dark:text-gray-400">Not published yet.</p>
            <div v-for="v in versions" :key="v.id" class="flex items-center gap-2 py-1.5 border-b border-gray-100 dark:border-gray-700">
              <span class="font-semibold text-gray-900 dark:text-white w-20">Version {{ v.version_number }}</span>
              <span class="flex-1 min-w-0 truncate text-gray-600 dark:text-gray-400">{{ v.notes || '' }} <small class="text-gray-400">{{ timeAgo(v.published_at) }}</small></span>
              <span v-if="v.current" class="text-[11px] px-1.5 py-0.5 rounded bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300">Latest</span>
              <button type="button" class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline" @click="viewVersion(v.id)">View</button>
              <button type="button" class="text-xs font-semibold text-gray-600 dark:text-gray-300 hover:underline" @click="restoreVersion(v)">Edit from this</button>
            </div>
          </section>

          <section>
            <div class="flex items-center justify-between mb-2">
              <h3 class="font-bold text-gray-900 dark:text-white">On eNote pages</h3>
              <button v-if="meta.version_number" type="button" class="text-xs font-bold text-indigo-600 dark:text-indigo-400 hover:underline" @click="settingsOpen = false; addToOpen = true">+ Add to eNote</button>
            </div>
            <p v-if="!placements.length" class="text-gray-500 dark:text-gray-400">Not on any page yet.</p>
            <div v-for="p in placements" :key="p.id" class="flex flex-wrap items-center gap-2 py-1.5 border-b border-gray-100 dark:border-gray-700">
              <span class="flex-1 min-w-[200px]">
                <b class="text-gray-900 dark:text-white">Page {{ p.page_number }}</b> of "{{ p.topic_title }}"<template v-if="p.class_label"> ({{ p.class_label }})</template>
                <small class="block text-gray-500 dark:text-gray-400">Shows version {{ p.version_number }}<template v-if="p.latest_version_number && p.version_number !== p.latest_version_number"> · version {{ p.latest_version_number }} is out</template></small>
              </span>
              <button v-if="p.latest_version_number && p.version_number !== p.latest_version_number" type="button" class="text-xs font-semibold text-green-700 dark:text-green-400 hover:underline" @click="placementToLatest(p)">Show latest</button>
              <a :href="router.resolve(enoteHref(p.topic_id)).href" class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">Open eNote</a>
              <button type="button" class="text-xs font-semibold text-gray-700 dark:text-gray-300 hover:underline" @click="moveId = p.id; settingsOpen = false; addToOpen = true">Move</button>
              <button type="button" class="text-xs font-semibold text-red-600 dark:text-red-400 hover:underline" @click="removePlacement(p)">Take off</button>
            </div>
          </section>
        </div>
        <div class="px-5 py-3 border-t border-gray-200 dark:border-gray-700 flex justify-between">
          <button type="button" class="px-3 py-2 text-sm font-semibold rounded-lg border border-red-300 text-red-700 dark:text-red-400" @click="deleteSim">Delete simulation</button>
          <button type="button" class="px-3 py-2 text-sm font-semibold rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200" @click="settingsOpen = false; if (metaDirty) save()">Done</button>
        </div>
      </div>
    </div>

    <!-- a published version, running -->
    <div v-if="versionView" class="fixed inset-0 z-[75] flex items-center justify-center bg-black/60 p-4" @click.self="versionView = null">
      <div class="bg-white dark:bg-gray-800 rounded-xl shadow-2xl w-full max-w-5xl p-4 flex flex-col gap-3">
        <div class="flex items-center justify-between">
          <h2 class="text-base font-bold text-gray-900 dark:text-white">Version {{ versionView.number }}</h2>
          <button type="button" class="px-3 py-1.5 text-sm font-semibold rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200" @click="versionView = null">Close</button>
        </div>
        <div class="h-[min(62vh,560px)]"><SimPlayer :doc="versionView.doc" :title="meta.title" always-run /></div>
      </div>
    </div>

    <!-- keyboard shortcuts -->
    <div v-if="keysOpen" class="fixed inset-0 z-[75] flex items-center justify-center bg-black/50 p-4" @click.self="keysOpen = false">
      <div class="bg-white dark:bg-gray-800 rounded-xl shadow-2xl w-full max-w-md p-5">
        <div class="flex items-center justify-between mb-3">
          <h2 class="text-base font-bold text-gray-900 dark:text-white">Keyboard shortcuts</h2>
          <button type="button" class="p-1.5 rounded-lg text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-700" aria-label="Close" @click="keysOpen = false">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18" /></svg>
          </button>
        </div>
        <table class="w-full text-sm">
          <tr v-for="k in SHORTCUTS" :key="k[0]" class="border-b border-gray-100 dark:border-gray-700">
            <td class="py-1.5 pr-3 whitespace-nowrap"><kbd v-for="part in k[0].split(' + ')" :key="part" class="sim-ed__kbd">{{ part }}</kbd></td>
            <td class="py-1.5 text-gray-700 dark:text-gray-300">{{ k[1] }}</td>
          </tr>
        </table>
      </div>
    </div>

    <SimAddToENote
      v-if="addToOpen"
      :simulation-id="simId"
      :simulation-title="meta.title"
      :move-placement-id="moveId"
      @close="addToOpen = false; moveId = null"
      @added="onAdded"
    />
  </div>
</template>

<script setup lang="ts">
import { computed, markRaw, onBeforeUnmount, onMounted, reactive, ref, shallowRef, toRaw } from 'vue'
import { useRoute, useRouter, onBeforeRouteLeave } from 'vue-router'
import axios from 'axios'
import SimCanvas from '@/components/simulation/SimCanvas.vue'
import SimInspector from '@/components/simulation/SimInspector.vue'
import SimBehaviour from '@/components/simulation/SimBehaviour.vue'
import SimPlayer from '@/components/simulation/SimPlayer.vue'
import SimAddToENote from '@/components/simulation/SimAddToENote.vue'
import SimStudentView from '@/components/simulation/SimStudentView.vue'
import { SimEngine, normalizeDoc } from '@/simulation/engine'
import { allCategories, allComponents, getComponent } from '@/simulation/registry'
import { checkFormula } from '@/simulation/expr'
import { renderThumb } from '@/simulation/thumb'
import { simApi, simEditUrl, simHome, enoteHref, inAdminArea } from '@/simulation/api'
import { TEMPLATES, type SimTemplate } from '@/simulation/templates'
import { templateThumb } from '@/simulation/thumb'
import { useThemeStore } from '@/stores/theme'
import { subjectLabel, newId, emptyDoc, type SimDoc, type SimObject } from '@/simulation/types'
import { timeAgo } from '@/components/dashboard/teacher/time'
import { useToastStore } from '@/stores/toast'
import { useConfirmStore } from '@/stores/confirm'

interface Version { id: number; version_number: number; title: string; notes: string | null; published_at: string; current: boolean }
interface Placement { id: number; topic_id: number; topic_title: string; page_number: number; class_label: string | null; version_number: number; latest_version_number: number | null; page_missing: boolean }

const route = useRoute()
const router = useRouter()
const toast = useToastStore()
const confirmStore = useConfirmStore()
const simId = computed(() => Number(route.params.id))

const TOOLS = [
  { key: 'select' as const, label: 'Select', title: 'Select, move, resize and turn parts (V)', icon: 'M5 3l14 8-6 2-2 6z' },
  { key: 'wire' as const, label: 'Connect', title: 'Connect circuit parts with wires (W)', icon: 'M4 18c4-10 12-2 16-12M4 18h0M20 6h0' },
  { key: 'measure' as const, label: 'Measure', title: 'Measure a distance and angle on the stage (M)', icon: 'M3 17L17 3l4 4L7 21zM7 13l2 2M10 10l2 2M13 7l2 2' },
  { key: 'pan' as const, label: 'Pan', title: 'Move around the stage (hold Space)', icon: 'M12 3v18M3 12h18M12 3l-3 3M12 3l3 3M12 21l-3-3M12 21l3-3M3 12l3-3M3 12l3 3M21 12l-3-3M21 12l-3 3' }
]

// ---- state ----
const loading = ref(true)
const loadError = ref('')
const canEdit = ref(false)
const meta = reactive({ title: '', subject: 'other', subject_id: null as number | null, description: '', visibility: 'private', version_number: null as number | null, template_key: null as string | null })
const metaDirty = ref(false)
const doc = reactive<SimDoc>(emptyDoc())
const engine = shallowRef<SimEngine | null>(null)
const selected = ref<string[]>([])
const tool = ref<'select' | 'wire' | 'measure' | 'pan'>('select')
const snap = ref(false)
const leftTab = ref<'library' | 'templates' | 'layers'>('library')
const rightTab = ref<'props' | 'behaviour'>('props')
const libSearch = ref('')
const openCats = ref(new Set<string>())
const preview = ref(false)
const previewDoc = ref<SimDoc | null>(null)
const dirty = ref(false)
const saving = ref(false)
const tick = ref(0)
const versions = ref<Version[]>([])
const placements = ref<Placement[]>([])
const lastPublishedHash = ref<string | null>(null)
const canvasRef = ref<InstanceType<typeof SimCanvas> | null>(null)
const settingsOpen = ref(false)
const publishOpen = ref(false)
const publishNotes = ref('')
const publishing = ref(false)
const publishError = ref('')
const published = ref<{ id: number; version_number: number } | null>(null)
const olderPlacements = ref<Placement[]>([])
const updatingVersions = ref(false)
const addToOpen = ref(false)
const moveId = ref<number | null>(null)
const versionView = ref<{ number: number; doc: SimDoc } | null>(null)
const theme = useThemeStore()
// follows the site's dark class, however it is switched (this button, the site's own toggle)
const isDark = ref(document.documentElement.classList.contains('dark'))
const themeWatch = new MutationObserver(() => { isDark.value = document.documentElement.classList.contains('dark') })
themeWatch.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] })
const keysOpen = ref(false)
const startHidden = ref(false)
const previewed = ref(false)
const savedOnce = ref(false)
const GUIDE_KEY = 'tusome.simGuideHidden'
const guideOpen = ref(localStorage.getItem(GUIDE_KEY) !== '1')
const guideAll = ref(false)
function toggleGuide() {
  guideOpen.value = !guideOpen.value
  try { localStorage.setItem(GUIDE_KEY, guideOpen.value ? '0' : '1') } catch { /* private mode */ }
}
const SHORTCUTS: [string, string][] = [
  ['Ctrl + S', 'Save'], ['Ctrl + Z', 'Undo'], ['Ctrl + Y', 'Redo'], ['Delete', 'Delete what is chosen'],
  ['Ctrl + D', 'Duplicate'], ['Ctrl + C', 'Copy'], ['Ctrl + V', 'Paste'], ['Ctrl + A', 'Choose everything'],
  ['Arrows', 'Nudge (Shift: 10 at a time)'], ['V', 'Select tool'], ['W', 'Connect (wires)'], ['M', 'Measure'],
  ['Space + drag', 'Move around the stage'], ['Wheel', 'Zoom in and out'], ['P', 'Play as student'], ['?', 'This list']
]

// the subjects of the teacher's department: the only ones a simulation can be for
const isAdmin = inAdminArea()
const deptSubjects = ref<{ id: number; name: string; key: string; department_name?: string | null }[]>([])
const subjectName = computed(() => deptSubjects.value.find(s => s.id === meta.subject_id)?.name || deptSubjects.value[0]?.name || subjectLabel(meta.subject))
axios.get(`${simApi()}/subjects`).then(r => { deptSubjects.value = r.data?.data?.subjects || [] }).catch(() => {})

const docRaw = (): SimDoc => toRaw(doc) as SimDoc
const snapshot = () => JSON.stringify(docRaw())
let savedSnapshot = ''

// ---- undo / redo ----
const past = ref<string[]>([])
const future = ref<string[]>([])
let current = ''
function commit() {
  engine.value?.sync()
  const s = snapshot()
  if (s === current) return
  past.value.push(current)
  if (past.value.length > 150) past.value.shift()
  future.value = []
  current = s
  dirty.value = s !== savedSnapshot || metaDirty.value
}
function restoreFrom(s: string) {
  const d = normalizeDoc(JSON.parse(s))
  Object.assign(doc, d)
  current = s
  engine.value?.sync()
  selected.value = selected.value.filter(id => doc.objects.some(o => o.id === id))
  dirty.value = s !== savedSnapshot || metaDirty.value
}
function undo() { if (!past.value.length) return; future.value.push(current); restoreFrom(past.value.pop()!) }
function redo() { if (!future.value.length) return; past.value.push(current); restoreFrom(future.value.pop()!) }

const hasUnpublished = computed(() => {
  void dirty.value
  return !!meta.version_number && lastPublishedHash.value !== null && lastPublishedHash.value !== current
})

// ---- library ----
const libCats = computed(() => {
  const q = libSearch.value.trim().toLowerCase()
  const comps = allComponents()
  return allCategories()
    .map(c => ({ ...c, items: comps.filter(d => d.category === c.key && (!q || d.label.toLowerCase().includes(q) || d.type.toLowerCase().includes(q))) }))
    .filter(c => c.items.length)
})
const toggleCat = (k: string) => { const s = new Set(openCats.value); if (s.has(k)) s.delete(k); else s.add(k); openCats.value = s }
const labelOf = (type: string) => getComponent(type)?.label || type
// each shelf of parts has its own colour (its dot and its icons)
const CAT_COLORS: Record<string, string> = {
  physics: '#2563eb', chemistry: '#9333ea', biology: '#16a34a', mathematics: '#ea580c', geography: '#0d9488',
  economics: '#ca8a04', tools: '#4f46e5', basic: '#64748b'
}
const catColor = (k: string) => CAT_COLORS[k] || '#2563eb'

// parts used lately, at the top of the library
const RECENT_KEY = 'tusome.simRecentParts'
const recentTypes = ref<string[]>((() => { try { return JSON.parse(localStorage.getItem(RECENT_KEY) || '[]') } catch { return [] } })())
const recentParts = computed(() => recentTypes.value.map(t => getComponent(t)).filter((d): d is NonNullable<typeof d> => !!d && d.type !== 'wire').slice(0, 6))
function rememberPart(type: string) {
  recentTypes.value = [type, ...recentTypes.value.filter(t => t !== type)].slice(0, 8)
  try { localStorage.setItem(RECENT_KEY, JSON.stringify(recentTypes.value)) } catch { /* private mode */ }
}

// templates: this simulation's subject first
const templateList = computed(() => [...TEMPLATES].sort((a, b) => Number(b.subject === meta.subject) - Number(a.subject === meta.subject)))
const thumbs = new Map<string, string>()
const thumbOf = (t: SimTemplate) => { if (!thumbs.has(t.key)) thumbs.set(t.key, templateThumb(t.key, t.build)); return thumbs.get(t.key)! }
async function applyTemplate(t: SimTemplate) {
  if (doc.objects.length && !await confirmStore.open({ title: `Use "${t.title}"?`, message: 'It replaces what is on the stage now. Undo (Ctrl+Z) brings your work back.', confirmLabel: 'Use it' })) return
  Object.assign(doc, normalizeDoc(t.build()))
  engine.value?.sync()
  selected.value = []
  startHidden.value = true
  commit()
  canvasRef.value?.fit?.()
  startRun()
  toast.success(`"${t.title}" is on the stage, running. Click any part to change it.`)
}

// the steps, ticked off as they are done
const steps = computed(() => [
  { key: 'part', title: 'Add parts', tip: 'Click or drag from Parts, or use a template', done: doc.objects.length > 0, goLabel: 'Parts', go: () => { leftTab.value = 'library'; startHidden.value = true } },
  { key: 'slider', title: 'Let students change something', tip: 'Click a part, press Slider next to a number', done: doc.controls.length > 0, goLabel: '', go: null },
  { key: 'preview', title: 'Try it', tip: 'Play as student shows it the way students meet it', done: previewed.value, goLabel: 'Play as student', go: () => togglePreview() },
  { key: 'save', title: 'Save', tip: 'Ctrl+S any time', done: savedOnce.value && !dirty.value, goLabel: 'Save', go: () => save() },
  { key: 'publish', title: 'Publish', tip: isAdmin ? 'Then the subject\'s teachers can use it' : 'Students only see published versions', done: !!meta.version_number && !hasUnpublished.value, goLabel: 'Publish', go: () => openPublish() },
  { key: 'enote', title: 'Put it on an eNote page', tip: 'Choose the eNote and the page', done: placements.value.length > 0, goLabel: 'Add', go: meta.version_number ? () => { addToOpen.value = true } : null }
])
const stepsDone = computed(() => steps.value.filter(s => s.done).length)
const nextStep = computed(() => steps.value.findIndex(s => !s.done))
const layersTopFirst = computed(() => [...doc.objects].reverse())
function onLibDrag(ev: DragEvent, type: string) {
  ev.dataTransfer?.setData('application/x-tusome-sim', type)
  ev.dataTransfer?.setData('text/plain', type)
  if (ev.dataTransfer) ev.dataTransfer.effectAllowed = 'copy'
}
function selectFromList(id: string, ev: MouseEvent) {
  selected.value = ev.shiftKey || ev.ctrlKey ? (selected.value.includes(id) ? selected.value.filter(x => x !== id) : [...selected.value, id]) : [id]
  rightTab.value = 'props'
}

// ---- names for formulas ----
const formulaNames = computed(() => {
  const out = ['t', 'playing']
  for (const v of doc.variables) out.push(v.name)
  for (const d of doc.derived) out.push(d.name)
  for (const o of doc.objects) {
    out.push(`${o.name}.x`, `${o.name}.y`)
    for (const k of getComponent(o.type)?.outputs || []) out.push(`${o.name}.${k.key}`)
  }
  return out
})
const formulaProblems = computed(() => {
  const names = formulaNames.value
  const bad: string[] = []
  const test = (f: string, where: string) => { const e = f ? checkFormula(f, names) : null; if (e) bad.push(`${where}: ${e}`) }
  for (const d of doc.derived) test(d.expr, d.name)
  for (const o of doc.objects) for (const [k, f] of Object.entries(o.bind)) test(f, `${o.name} ${k}`)
  for (const r of doc.rules) { test(r.when, 'a rule'); if (r.action === 'set') test(r.expr, 'a rule') }
  return bad
})

// ---- adding and changing parts ----
function freeName(base: string) {
  const used = new Set([...doc.objects.map(o => o.name), ...doc.variables.map(v => v.name), ...doc.derived.map(d => d.name)])
  const b = base.replace(/[^A-Za-z0-9_]/g, '') || 'part'
  let i = 1
  while (used.has(`${b}${i}`)) i++
  return `${b}${i}`
}
function addObject(type: string, x: number, y: number) {
  const def = getComponent(type)
  if (!def) return
  if (doc.objects.length >= 400) { toast.error('A simulation holds 400 parts at most'); return }
  const o: SimObject = { id: newId(), type, name: freeName(type), x, y, w: def.size[0], h: def.size[1], rotation: 0, visible: true, locked: false, draggable: false, props: {}, bind: {} }
  // parts that work with another (a point on a plane, equilibrium of a demand and a supply curve) find one
  for (const p of def.props) {
    if (p.type !== 'object' || !p.objectTypes?.length) continue
    const match = [...doc.objects].reverse().find(x => p.objectTypes!.includes(x.type))
    if (match) o.props[p.key] = match.name
  }
  doc.objects.push(o)
  rememberPart(type)
  startHidden.value = true
  selected.value = [o.id]
  rightTab.value = 'props'
  tool.value = 'select'
  commit()
}
function addAtCentre(type: string) {
  const c = canvasRef.value?.centre?.()
  const st = doc.stage
  const x = c && c.x > 0 && c.x < st.width ? c.x : st.width / 2
  const y = c && c.y > 0 && c.y < st.height ? c.y : st.height / 2
  addObject(type, Math.round(x), Math.round(y))
}
function addWire(v: { from: string; fromEnd: 'a' | 'b'; to: string; toEnd: 'a' | 'b' }) {
  const o: SimObject = { id: newId(), type: 'wire', name: freeName('wire'), x: 0, y: 0, w: 10, h: 10, rotation: 0, visible: true, locked: false, draggable: false, props: { from: v.from, fromEnd: v.fromEnd, to: v.to, toEnd: v.toEnd }, bind: {} }
  doc.objects.push(o)
  commit()
  toast.success(`Connected ${v.from} to ${v.to}`)
}
let clipboard: SimObject[] = []
function duplicateSelected(offset = 20, from?: SimObject[]) {
  const src = from || doc.objects.filter(o => selected.value.includes(o.id))
  if (!src.length) return
  const ids: string[] = []
  for (const s of src) {
    const c: SimObject = JSON.parse(JSON.stringify(s))
    c.id = newId()
    c.name = freeName(s.name.replace(/\d+$/, ''))
    c.x += offset; c.y += offset
    c.locked = false
    doc.objects.push(c)
    ids.push(c.id)
  }
  selected.value = ids
  commit()
}
function deleteSelected() {
  if (!selected.value.length) return
  const gone = new Set(doc.objects.filter(o => selected.value.includes(o.id)).map(o => o.name))
  doc.objects = doc.objects.filter(o => !selected.value.includes(o.id))
  // wires left without an end go too
  doc.objects = doc.objects.filter(o => !(o.type === 'wire' && (gone.has(String(o.props.from)) || gone.has(String(o.props.to)))))
  selected.value = []
  commit()
}
function reorder(how: 'front' | 'back' | 'forward' | 'backward') {
  const ids = new Set(selected.value)
  const list = [...doc.objects]
  if (how === 'front') doc.objects = [...list.filter(o => !ids.has(o.id)), ...list.filter(o => ids.has(o.id))]
  else if (how === 'back') doc.objects = [...list.filter(o => ids.has(o.id)), ...list.filter(o => !ids.has(o.id))]
  else {
    const d = how === 'forward' ? 1 : -1
    const order = d > 0 ? [...list.keys()].reverse() : [...list.keys()]
    for (const i of order) {
      if (!ids.has(list[i].id)) continue
      const j = i + d
      if (j < 0 || j >= list.length || ids.has(list[j].id)) continue
      ;[list[i], list[j]] = [list[j], list[i]]
    }
    doc.objects = list
  }
  commit()
}
function onAction(a: string) {
  if (a === 'duplicate') duplicateSelected()
  else if (a === 'delete') deleteSelected()
  else reorder(a as 'front' | 'back' | 'forward' | 'backward')
}

// ---- keys ----
const typing = (el: EventTarget | null) => el instanceof HTMLElement && (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA' || el.tagName === 'SELECT' || el.isContentEditable)
function onCanvasKey(ev: KeyboardEvent) {
  const mod = ev.ctrlKey || ev.metaKey
  if ((ev.key === 'Delete' || ev.key === 'Backspace') && selected.value.length) { ev.preventDefault(); deleteSelected(); return }
  if (mod && ev.key.toLowerCase() === 'd') { ev.preventDefault(); duplicateSelected(); return }
  if (mod && ev.key.toLowerCase() === 'c') { clipboard = JSON.parse(JSON.stringify(doc.objects.filter(o => selected.value.includes(o.id)))); return }
  if (mod && ev.key.toLowerCase() === 'v' && clipboard.length) { ev.preventDefault(); duplicateSelected(20, clipboard); return }
  if (mod && ev.key.toLowerCase() === 'a') { ev.preventDefault(); selected.value = doc.objects.map(o => o.id); return }
  if (!mod && !ev.altKey) {
    const k = ev.key.toLowerCase()
    if (k === 'v') tool.value = 'select'
    else if (k === 'w') tool.value = 'wire'
    else if (k === 'm') tool.value = 'measure'
  }
}
function onWindowKey(ev: KeyboardEvent) {
  if (!canEdit.value) return
  if (preview.value) { if (ev.key === 'Escape' || (ev.key.toLowerCase() === 'p' && !typing(ev.target))) togglePreview(); return }
  const mod = ev.ctrlKey || ev.metaKey
  if (mod && ev.key.toLowerCase() === 's') { ev.preventDefault(); save(); return }
  if (typing(ev.target)) return
  if (!mod && ev.key === '?') { keysOpen.value = !keysOpen.value; return }
  if (!mod && !ev.altKey && ev.key.toLowerCase() === 'p' && !keysOpen.value) { togglePreview(); return }
  if (mod && ev.key.toLowerCase() === 'z' && !ev.shiftKey) { ev.preventDefault(); undo() }
  else if (mod && (ev.key.toLowerCase() === 'y' || (ev.key.toLowerCase() === 'z' && ev.shiftKey))) { ev.preventDefault(); redo() }
}

// ---- loading / saving ----
async function load() {
  loading.value = true
  loadError.value = ''
  try {
    const res = await axios.get(simEditUrl(simId.value))
    const d = res.data.data
    Object.assign(meta, {
      title: d.simulation.title, subject: d.simulation.subject, subject_id: d.simulation.subject_id, description: d.simulation.description, visibility: d.simulation.visibility,
      version_number: d.simulation.version_number, template_key: d.simulation.template_key
    })
    canEdit.value = !!d.simulation.can_edit
    versions.value = d.versions || []
    placements.value = d.placements || []
    Object.assign(doc, normalizeDoc(d.doc))
    engine.value = markRaw(new SimEngine(docRaw(), { editing: true }))
    current = savedSnapshot = snapshot()
    savedOnce.value = doc.objects.length > 0
    lastPublishedHash.value = d.simulation.version_number ? (d.simulation.has_unpublished_changes ? '' : current) : null
    past.value = []
    future.value = []
    dirty.value = false
    metaDirty.value = false
    // it opens running, the way students will see it move
    if (canEdit.value && doc.objects.length) startRun()
  } catch (err: any) {
    loadError.value = err?.response?.status === 404 ? 'This simulation was not found.' : err?.response?.data?.message || 'Could not load the simulation'
  } finally {
    loading.value = false
  }
}
async function refreshPlacements() {
  try {
    const res = await axios.get(simEditUrl(simId.value))
    versions.value = res.data.data.versions || []
    placements.value = res.data.data.placements || []
    meta.version_number = res.data.data.simulation.version_number
  } catch { /* the lists stay as they were */ }
}
async function save(quiet = false): Promise<boolean> {
  if (!canEdit.value) return false
  if (!meta.title.trim()) { toast.error('Give the simulation a name'); return false }
  saving.value = true
  try {
    const body: Record<string, unknown> = { doc: docRaw(), thumbnail: renderThumb(docRaw(), 320, 0.6) }
    if (metaDirty.value) Object.assign(body, { title: meta.title.trim(), subject_id: meta.subject_id, description: meta.description, visibility: meta.visibility })
    const res = await axios.put(`${simApi()}/${simId.value}`, body)
    savedSnapshot = current = snapshot()
    metaDirty.value = false
    dirty.value = false
    if (res.data?.data?.has_unpublished_changes === false) lastPublishedHash.value = current
    savedOnce.value = true
    if (!quiet) toast.success('Saved')
    return true
  } catch (err: any) {
    toast.error(err?.response?.data?.message || 'Could not save')
    return false
  } finally {
    saving.value = false
  }
}
async function saveAs() {
  const title = await confirmStore.ask({ title: 'Save as', message: 'A new simulation of your own, with everything as it is now. This one stays as it was last saved.', placeholder: 'Name', value: `${meta.title} (copy)`, confirmLabel: 'Save as' })
  if (!title) return
  try {
    const res = await axios.post(`${simApi()}/${simId.value}/duplicate`, { title, doc: docRaw() })
    dirty.value = false
    toast.success('Saved as a new simulation')
    router.push(`${simHome()}/${res.data.data.id}`)
  } catch (err: any) {
    toast.error(err?.response?.data?.message || 'Could not save a copy')
  }
}
async function copyToMine() {
  try {
    const res = await axios.post(`${simApi()}/${simId.value}/duplicate`, {})
    toast.success('Copied to your simulations')
    router.push(`${simHome()}/${res.data.data.id}`)
  } catch (err: any) {
    toast.error(err?.response?.data?.message || 'Could not copy it')
  }
}
async function resetToSaved() {
  if (!await confirmStore.open({ title: 'Go back to the last save?', message: 'Changes since you last saved are dropped.', confirmLabel: 'Go back', danger: true })) return
  past.value.push(current)
  restoreFrom(savedSnapshot)
  dirty.value = metaDirty.value
}
const playNote = computed(() => {
  if (!canEdit.value) return ''
  if (dirty.value) return 'You are playing your latest changes. They are not saved yet: students see them only after you Save and Publish.'
  if (!meta.version_number) return 'Not published yet: students see it only after you Publish it and put it on an eNote page.'
  if (hasUnpublished.value) return 'Students still see the last published version. Publish to give them these changes.'
  return ''
})
// ---- the stage running in the editor (it starts by itself when the simulation opens) ----
const running = ref(false)
const enginePlaying = ref(false)
let runWatch: ReturnType<typeof setInterval> | null = null
function startRun() {
  const e = engine.value
  if (!e) return
  e.pause()
  e.editing = false
  e.reset()
  e.play()
  running.value = true
  enginePlaying.value = true
}
function stopRun() {
  const e = engine.value
  running.value = false
  enginePlaying.value = false
  if (!e) return
  e.pause()
  e.editing = true
  e.reset()
}
/** grabbing a part to move it: back to the start, where its place is set */
function onGrab() { if (running.value) stopRun() }
// the simulation can stop itself (a rule, a ball that lands): the bar then offers Run again
runWatch = setInterval(() => { enginePlaying.value = !!engine.value?.playing }, 250)

function togglePreview() {
  if (!preview.value) {
    previewDoc.value = JSON.parse(snapshot())
    previewed.value = true
  }
  preview.value = !preview.value
}

// ---- publishing ----
function openPublish() {
  published.value = null
  publishNotes.value = ''
  publishError.value = ''
  publishOpen.value = true
}
async function publish() {
  publishing.value = true
  publishError.value = ''
  try {
    if (dirty.value && !await save(true)) { publishing.value = false; return }
    const res = await axios.post(`${simApi()}/${simId.value}/publish`, { notes: publishNotes.value })
    published.value = res.data.data.version
    olderPlacements.value = res.data.data.older_placements || []
    meta.version_number = published.value!.version_number
    lastPublishedHash.value = current
    refreshPlacements()
  } catch (err: any) {
    publishError.value = err?.response?.data?.message || 'Could not publish'
  } finally {
    publishing.value = false
  }
}
async function updateOlder() {
  updatingVersions.value = true
  try {
    const res = await axios.post(`${simApi()}/placements/update-version`, { placement_ids: olderPlacements.value.map(p => p.id) })
    toast.success(res.data?.message || 'Updated')
    olderPlacements.value = []
    refreshPlacements()
  } catch (err: any) {
    toast.error(err?.response?.data?.message || 'Could not update them')
  } finally {
    updatingVersions.value = false
  }
}

// ---- versions / placements ----
async function viewVersion(vid: number) {
  try {
    const res = await axios.get(`${simApi()}/${simId.value}/versions/${vid}`)
    versionView.value = { number: res.data.data.version.version_number, doc: normalizeDoc(res.data.data.doc) }
  } catch (err: any) {
    toast.error(err?.response?.data?.message || 'Could not open that version')
  }
}
async function restoreVersion(v: Version) {
  if (!await confirmStore.open({ title: `Edit from version ${v.version_number}?`, message: 'Your working copy becomes that version (unsaved changes are dropped). Published versions and pages are not changed.', confirmLabel: 'Use it' })) return
  try {
    const res = await axios.post(`${simApi()}/${simId.value}/versions/${v.id}/restore`)
    const s = JSON.stringify(normalizeDoc(res.data.data.doc))
    past.value.push(current)
    savedSnapshot = s
    restoreFrom(s)
    dirty.value = false
    toast.success(res.data?.message || 'Done')
    settingsOpen.value = false
  } catch (err: any) {
    toast.error(err?.response?.data?.message || 'Could not do that')
  }
}
async function placementToLatest(p: Placement) {
  try {
    await axios.put(`${simApi()}/placements/${p.id}`, { version: 'latest' })
    toast.success(`Page ${p.page_number} now shows the latest version`)
    refreshPlacements()
  } catch (err: any) {
    toast.error(err?.response?.data?.message || 'Could not update it')
  }
}
async function removePlacement(p: Placement) {
  if (!await confirmStore.open({ title: 'Take it off this page?', message: `It comes off page ${p.page_number} of "${p.topic_title}". The rest of the page and the simulation itself stay.`, confirmLabel: 'Take off', danger: true })) return
  try {
    await axios.delete(`${simApi()}/placements/${p.id}`)
    toast.success('Taken off the page')
    refreshPlacements()
  } catch (err: any) {
    toast.error(err?.response?.data?.message || 'Could not take it off')
  }
}
function onAdded(v: { message: string }) {
  addToOpen.value = false
  moveId.value = null
  toast.success(v.message)
  refreshPlacements()
}
async function deleteSim() {
  const n = placements.value.length
  if (!await confirmStore.open({
    title: 'Delete this simulation?',
    message: n ? `It is on ${n} eNote page${n === 1 ? '' : 's'} and will be taken off ${n === 1 ? 'it' : 'them'} (the rest of each page stays).` : 'It will be deleted.',
    confirmLabel: 'Delete', danger: true
  })) return
  try {
    await axios.delete(`${simApi()}/${simId.value}`, { params: n ? { remove_placements: 1 } : {} })
    dirty.value = false
    toast.success('Simulation deleted')
    router.push(simHome())
  } catch (err: any) {
    toast.error(err?.response?.data?.message || 'Could not delete it')
  }
}

// ---- leaving with unsaved work ----
const beforeUnload = (e: BeforeUnloadEvent) => { if (dirty.value) { e.preventDefault(); e.returnValue = '' } }
onBeforeRouteLeave(async () => {
  if (!dirty.value) return true
  return await confirmStore.open({ title: 'Leave without saving?', message: 'Your changes since the last save will be lost.', confirmLabel: 'Leave', danger: true })
})

let tickTimer: ReturnType<typeof setInterval> | null = null
onMounted(async () => {
  window.addEventListener('keydown', onWindowKey)
  window.addEventListener('beforeunload', beforeUnload)
  tickTimer = setInterval(() => { tick.value++ }, 300)
  await load()
  const firstCat = libCats.value.find(c => c.key === meta.subject) || libCats.value[0]
  if (firstCat) openCats.value = new Set([firstCat.key, 'basic'])
})
onBeforeUnmount(() => {
  if (runWatch) clearInterval(runWatch)
  window.removeEventListener('keydown', onWindowKey)
  window.removeEventListener('beforeunload', beforeUnload)
  if (tickTimer) clearInterval(tickTimer)
  themeWatch.disconnect()
})
</script>

<style scoped>
/* the Studio's colours: its panels (inspector, behaviour, canvas) read the same --se-* names */
.sim-ed {
  --se-bg: #eef2f7; --se-panel: #fff; --se-panel2: #f6f8fb; --se-border: #e6eaf0; --se-border2: #d5dce6;
  --se-text: #0f172a; --se-text2: #334155; --se-muted: #64748b; --se-faint: #94a3b8;
  --se-input: #fff; --se-hover: #f1f5f9; --se-accent: #2563eb; --se-accent-soft: #eef4ff; --se-accent-text: #1d4ed8;
  --se-formula-bg: #f5f3ff; --se-bad-bg: #fef2f2; --se-danger: #dc2626; --se-ok-bg: #dcfce7; --se-ok-text: #166534;
  --se-shadow: 0 1px 2px rgba(15, 23, 42, 0.05), 0 4px 14px rgba(15, 23, 42, 0.06);
  --se-shadow-lg: 0 18px 50px rgba(15, 23, 42, 0.18);
  --se-ring: 0 0 0 3px rgba(37, 99, 235, 0.18);
  position: fixed; inset: 0; z-index: 60; display: flex; flex-direction: column; background: var(--se-bg); color: var(--se-text);
  font-feature-settings: 'cv11', 'ss01';
}
.sim-ed.is-dark {
  --se-bg: #070b14; --se-panel: #0f1522; --se-panel2: #151d2d; --se-border: #1f2a3c; --se-border2: #2d3a50;
  --se-text: #f1f5f9; --se-text2: #cbd5e1; --se-muted: #94a3b8; --se-faint: #64748b;
  --se-input: #0b111c; --se-hover: #1a2436; --se-accent: #3b82f6; --se-accent-soft: rgba(59, 130, 246, 0.16); --se-accent-text: #93c5fd;
  --se-formula-bg: rgba(124, 58, 237, 0.16); --se-bad-bg: rgba(220, 38, 38, 0.16); --se-danger: #f87171; --se-ok-bg: rgba(22, 163, 74, 0.18); --se-ok-text: #86efac;
  --se-shadow: 0 1px 2px rgba(0, 0, 0, 0.4), 0 4px 14px rgba(0, 0, 0, 0.3);
  --se-shadow-lg: 0 18px 50px rgba(0, 0, 0, 0.55);
  --se-ring: 0 0 0 3px rgba(59, 130, 246, 0.3);
  color-scheme: dark;
}
.sim-ed button { transition: background-color 0.15s, color 0.15s, border-color 0.15s, box-shadow 0.15s, transform 0.15s; }

/* ---- top bar ---- */
.sim-ed__top { position: relative; z-index: 3; display: flex; align-items: center; gap: 10px; padding: 8px 14px; min-height: 58px; background: var(--se-panel); border-bottom: 1px solid var(--se-border); box-shadow: 0 1px 0 rgba(15, 23, 42, 0.02), 0 2px 10px rgba(15, 23, 42, 0.04); flex-wrap: wrap; }
.sim-ed__logo { flex: none; width: 34px; height: 34px; border-radius: 10px; display: flex; align-items: center; justify-content: center; background: var(--se-accent); color: #fff; box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3); }
.sim-ed__icon { padding: 7px; border-radius: 10px; color: var(--se-text2); }
.sim-ed__icon:hover { background: var(--se-hover); color: var(--se-text); }
.sim-ed__title { font-weight: 800; font-size: 15.5px; letter-spacing: -0.01em; border: 1px solid transparent; border-radius: 8px; padding: 1px 6px; background: transparent; color: var(--se-text); min-width: 120px; max-width: 380px; }
.sim-ed__title:hover { background: var(--se-hover); }
.sim-ed__title:focus { border-color: var(--se-accent); box-shadow: var(--se-ring); outline: none; background: var(--se-input); }
.sim-ed__status { display: flex; align-items: center; gap: 6px; padding: 2px 0 0 6px; font-size: 11px; color: var(--se-muted); white-space: nowrap; overflow: hidden; }
.sim-ed__pill { display: inline-flex; align-items: center; padding: 1px 8px; border-radius: 999px; font-weight: 700; background: var(--se-panel2); border: 1px solid var(--se-border); color: var(--se-text2); }
.sim-ed__pill--ok { background: var(--se-ok-bg); border-color: transparent; color: var(--se-ok-text); }
.sim-ed__pill--draft { background: rgba(245, 158, 11, 0.14); border-color: transparent; color: #b45309; }
.is-dark .sim-ed__pill--draft { color: #fbbf24; }
.sim-ed__saved { display: inline-flex; align-items: center; gap: 5px; font-weight: 600; color: var(--se-ok-text); }
.sim-ed__saved i { width: 7px; height: 7px; border-radius: 50%; background: #22c55e; box-shadow: 0 0 0 3px rgba(34, 197, 94, 0.18); }
.sim-ed__saved.is-dirty { color: #b45309; }
.is-dark .sim-ed__saved.is-dirty { color: #fbbf24; }
.sim-ed__saved.is-dirty i { background: #f59e0b; box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.2); }
.sim-ed__saved.is-saving i { animation: sim-ed-pulse 0.9s ease-in-out infinite; }
@keyframes sim-ed-pulse { 50% { opacity: 0.3; } }
.sim-ed__group { display: flex; align-items: center; gap: 2px; padding: 3px; border: 1px solid var(--se-border); border-radius: 12px; background: var(--se-panel2); }
.sim-ed__tool { display: inline-flex; align-items: center; gap: 5px; height: 32px; padding: 0 10px; border-radius: 9px; font-size: 12.5px; font-weight: 600; color: var(--se-text2); }
.sim-ed__tool:hover:not(:disabled) { background: var(--se-panel); color: var(--se-text); box-shadow: 0 1px 2px rgba(15, 23, 42, 0.08); }
.sim-ed__tool.on { background: var(--se-accent); color: #fff; box-shadow: 0 2px 8px rgba(37, 99, 235, 0.35); }
.sim-ed__tool:disabled { opacity: 0.35; }
.sim-ed__btn { display: inline-flex; align-items: center; gap: 6px; height: 32px; padding: 0 12px; border-radius: 9px; font-size: 12.5px; font-weight: 700; color: var(--se-text2); }
.sim-ed__btn:hover:not(:disabled) { background: var(--se-panel); color: var(--se-text); box-shadow: 0 1px 2px rgba(15, 23, 42, 0.08); }
.sim-ed__btn:disabled { opacity: 0.4; }
.sim-ed__btn.on { background: var(--se-accent-soft); color: var(--se-accent-text); }
.sim-ed__btn--save { background: var(--se-accent); color: #fff; box-shadow: 0 2px 8px rgba(37, 99, 235, 0.3); }
.sim-ed__btn--save:hover:not(:disabled) { background: #1d4ed8 !important; color: #fff !important; transform: translateY(-1px); }
.sim-ed__btn--save:disabled { box-shadow: none; }
.sim-ed__btn--pub { background: #16a34a; color: #fff; box-shadow: 0 2px 8px rgba(22, 163, 74, 0.3); }
.sim-ed__btn--pub:hover:not(:disabled) { background: #15803d !important; color: #fff !important; transform: translateY(-1px); }
.sim-ed__btn--play { background: rgba(22, 163, 74, 0.1); color: #15803d; }
.sim-ed__btn--play:hover:not(:disabled) { background: rgba(22, 163, 74, 0.18) !important; color: #166534 !important; }
.is-dark .sim-ed__btn--play { color: #4ade80; background: rgba(74, 222, 128, 0.12); }
.is-dark .sim-ed__btn--play:hover:not(:disabled) { color: #86efac !important; }

/* ---- layout ---- */
.sim-ed__body { flex: 1; min-height: 0; display: flex; }
.sim-ed__left { width: 252px; flex: none; display: flex; flex-direction: column; background: var(--se-panel); border-right: 1px solid var(--se-border); }
.sim-ed__right { width: 312px; flex: none; display: flex; flex-direction: column; background: var(--se-panel); border-left: 1px solid var(--se-border); }
.sim-ed__centre { flex: 1; min-width: 0; position: relative; }
.sim-ed__tabs { display: flex; gap: 2px; margin: 10px 10px 4px; padding: 3px; border-radius: 11px; background: var(--se-panel2); border: 1px solid var(--se-border); flex: none; }
.sim-ed__tabs button { flex: 1; padding: 6px 4px; border-radius: 8px; font-size: 12.5px; font-weight: 700; color: var(--se-muted); }
.sim-ed__tabs button:hover { color: var(--se-text); }
.sim-ed__tabs button.on { background: var(--se-panel); color: var(--se-text); box-shadow: 0 1px 3px rgba(15, 23, 42, 0.12); }
.is-dark .sim-ed__tabs button.on { background: var(--se-hover); }
.sim-ed__tabs small { color: var(--se-faint); font-weight: 600; margin-left: 2px; }
.sim-ed__scroll { flex: 1; overflow-y: auto; min-height: 0; scrollbar-width: thin; scrollbar-color: var(--se-border2) transparent; }
.sim-ed__lefttip { padding: 0 12px 8px; font-size: 11.5px; line-height: 1.45; color: var(--se-muted); }
.sim-ed__tabs + .sim-ed__scroll > .sim-ed__lefttip:first-child { padding-top: 6px; }

/* ---- the parts library ---- */
.sim-ed__searchwrap { position: relative; display: block; margin: 6px 10px 8px; color: var(--se-faint); }
.sim-ed__searchwrap svg { position: absolute; left: 10px; top: 50%; transform: translateY(-50%); pointer-events: none; }
.sim-ed__search { width: 100%; height: 34px; padding: 0 10px 0 32px; font-size: 12.5px; border: 1px solid var(--se-border2); border-radius: 10px; background: var(--se-panel2); color: var(--se-text); }
.sim-ed__search:focus { outline: none; border-color: var(--se-accent); box-shadow: var(--se-ring); background: var(--se-input); }
.sim-ed__cat { --cat: var(--se-accent); padding: 2px 0; }
.sim-ed__cat + .sim-ed__cat { border-top: 1px solid var(--se-border); }
.sim-ed__cathead { width: 100%; display: flex; align-items: center; gap: 7px; padding: 8px 12px; font-size: 12px; font-weight: 800; letter-spacing: 0.01em; color: var(--se-text2); }
.sim-ed__cathead:hover { color: var(--se-text); }
.sim-ed__catdot { width: 8px; height: 8px; border-radius: 3px; background: var(--cat); flex: none; }
.sim-ed__cathead small { color: var(--se-faint); font-weight: 600; padding: 0 6px; border-radius: 999px; background: var(--se-panel2); }
.sim-ed__items { display: grid; grid-template-columns: 1fr 1fr; gap: 6px; padding: 0 10px 10px; }
.sim-ed__item { display: flex; flex-direction: column; align-items: center; gap: 5px; padding: 9px 4px 8px; border: 1px solid var(--se-border); border-radius: 12px; font-size: 11px; font-weight: 600; color: var(--se-text2); cursor: grab; background: var(--se-panel); text-align: center; line-height: 1.15; }
.sim-ed__item:hover { border-color: color-mix(in srgb, var(--cat) 45%, transparent); box-shadow: var(--se-shadow); transform: translateY(-1px); color: var(--se-text); }
.sim-ed__item:active { cursor: grabbing; transform: scale(0.97); }
.sim-ed__item svg { width: 34px; height: 34px; padding: 6px; border-radius: 10px; color: var(--cat); background: color-mix(in srgb, var(--cat) 11%, transparent); }
.sim-ed__tpl { display: flex; align-items: center; gap: 10px; width: calc(100% - 20px); margin: 0 10px 6px; padding: 6px; border: 1px solid var(--se-border); border-radius: 12px; background: var(--se-panel); text-align: left; }
.sim-ed__tpl:hover { border-color: rgba(37, 99, 235, 0.45); box-shadow: var(--se-shadow); transform: translateY(-1px); }
.sim-ed__tpl img { width: 78px; height: 44px; object-fit: cover; border-radius: 8px; flex: none; background: #fff; border: 1px solid var(--se-border); }
.sim-ed__tpl span { display: flex; flex-direction: column; min-width: 0; font-size: 12px; line-height: 1.3; color: var(--se-text); }
.sim-ed__tpl small { color: var(--se-muted); font-size: 11px; }
.sim-ed__tpl--big { flex-direction: column; align-items: stretch; width: auto; margin: 0; padding: 7px; gap: 7px; }
.sim-ed__tpl--big img { width: 100%; height: auto; aspect-ratio: 16 / 9; }
.sim-ed__layer { display: flex; align-items: center; gap: 4px; margin: 1px 8px; padding: 6px 8px; font-size: 12px; cursor: pointer; border-radius: 9px; color: var(--se-text); }
.sim-ed__layer:hover { background: var(--se-hover); }
.sim-ed__layer small { color: var(--se-faint); }
.sim-ed__layer.on { background: var(--se-accent-soft); box-shadow: inset 3px 0 0 var(--se-accent); }
.sim-ed__layer button { width: 24px; font-size: 12px; opacity: 0.65; border-radius: 6px; }
.sim-ed__layer button:hover { opacity: 1; background: var(--se-panel); }

/* ---- an empty stage: how to begin ---- */
.sim-ed__start { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; padding: 20px; pointer-events: none; }
.sim-ed__startcard { pointer-events: auto; width: 100%; max-width: 680px; padding: 24px; border-radius: 18px; background: var(--se-panel); border: 1px solid var(--se-border); box-shadow: var(--se-shadow-lg); }
.sim-ed__startcard h2 { font-size: 20px; font-weight: 800; letter-spacing: -0.02em; color: var(--se-text); }
.sim-ed__startcard > p { font-size: 13px; color: var(--se-muted); margin: 4px 0 16px; }
.sim-ed__startgrid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; }
.sim-ed__startbtns { display: flex; justify-content: flex-end; gap: 8px; margin-top: 16px; }
@media (max-width: 1250px) { .sim-ed__startgrid { grid-template-columns: repeat(2, 1fr); } }

/* ---- the steps ---- */
.sim-ed__guide { position: absolute; left: 14px; bottom: 14px; width: 300px; max-width: calc(100% - 28px); border-radius: 16px; background: color-mix(in srgb, var(--se-panel) 92%, transparent); backdrop-filter: blur(10px); border: 1px solid var(--se-border); box-shadow: var(--se-shadow-lg); font-size: 12px; z-index: 2; overflow: hidden; }
.sim-ed__guidehead { display: flex; align-items: center; gap: 8px; padding: 8px 8px 8px 14px; border-bottom: 1px solid var(--se-border); }
.sim-ed__guidehead b { font-size: 13px; color: var(--se-text); }
.sim-ed__guidehead small { flex: 1; color: var(--se-muted); }
.sim-ed__guide ol { padding: 8px; display: flex; flex-direction: column; gap: 3px; }
.sim-ed__guide li { display: flex; align-items: center; gap: 9px; padding: 6px; border-radius: 10px; color: var(--se-text2); }
.sim-ed__guide li b { display: block; font-weight: 700; }
.sim-ed__guide li small { display: block; color: var(--se-muted); font-size: 11px; line-height: 1.3; }
.sim-ed__guide li.next { background: var(--se-accent-soft); }
.sim-ed__guide li.done b { color: var(--se-muted); text-decoration: line-through; font-weight: 600; }
.sim-ed__tick { flex: none; width: 24px; height: 24px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 800; border: 1.5px solid var(--se-border2); color: var(--se-muted); background: var(--se-panel); }
.sim-ed__guide li.done .sim-ed__tick { background: #16a34a; border-color: #16a34a; color: #fff; }
.sim-ed__guide li.next .sim-ed__tick { border-color: var(--se-accent); color: var(--se-accent); }
.sim-ed__guidemore { font-size: 11px; font-weight: 700; color: var(--se-accent-text); padding: 3px 8px; border-radius: 7px; }
.sim-ed__guidemore:hover { background: var(--se-hover); }
.sim-ed__guidedone { padding: 10px 14px 12px; color: var(--se-ok-text); font-weight: 600; }
.sim-ed__go { flex: none; padding: 4px 10px; border-radius: 8px; font-size: 11px; font-weight: 800; background: var(--se-accent); color: #fff; box-shadow: 0 2px 6px rgba(37, 99, 235, 0.3); }
.sim-ed__go:hover { background: #1d4ed8; }
.sim-ed__kbd { display: inline-block; min-width: 22px; padding: 1px 6px; margin-right: 3px; border: 1px solid #cbd5e1; border-bottom-width: 2px; border-radius: 6px; font-size: 11.5px; font-weight: 700; text-align: center; font-family: ui-monospace, monospace; }
.sim-ed__run { position: absolute; left: 50%; bottom: 14px; transform: translateX(-50%); z-index: 2; display: flex; align-items: center; gap: 8px; padding: 4px 4px 4px 12px; border-radius: 999px; background: color-mix(in srgb, var(--se-panel) 92%, transparent); backdrop-filter: blur(10px); border: 1px solid var(--se-border); box-shadow: var(--se-shadow); font-size: 12px; white-space: nowrap; }
.sim-ed__runtext { font-weight: 700; color: var(--se-text2); }
.sim-ed__rundot { width: 8px; height: 8px; border-radius: 50%; background: #22c55e; box-shadow: 0 0 0 3px rgba(34, 197, 94, 0.22); animation: sim-ed-pulse 1.2s ease-in-out infinite; }
.sim-ed__run button { display: inline-flex; align-items: center; gap: 5px; height: 28px; padding: 0 12px; border-radius: 999px; font-weight: 800; font-size: 12px; background: var(--se-hover); color: var(--se-text); }
.sim-ed__run button:hover { background: var(--se-border); }
.sim-ed__run button.is-go { background: #16a34a; color: #fff; box-shadow: 0 2px 8px rgba(22, 163, 74, 0.3); }
.sim-ed__run button.is-go:hover { background: #15803d; }
@media (max-width: 1100px) { .sim-ed__left { width: 208px; } .sim-ed__right { width: 268px; } }
@media (prefers-reduced-motion: reduce) { .sim-ed button { transition: none; } .sim-ed__item:hover, .sim-ed__tpl:hover { transform: none; } }
</style>
