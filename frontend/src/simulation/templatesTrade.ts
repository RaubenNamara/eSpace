/**
 * Geography: Trade. Ready-made simulations on barter, visible and invisible trade, the balance and
 * terms of trade, home trade (the chain of distribution), import duty, comparative advantage,
 * exchange rates, the cost of moving goods and trade blocs (EAC), exports and imports, and economic
 * integration (its steps, trade deflection, a bigger market, unequal gains, one currency).
 * The starting figures are examples a teacher can change; every number shown is worked out from the
 * formulas here (no made-up data).
 */
import { emptyDoc, newId, type SimDoc, type SimObject, type SimVariable, type SimControl, type SimDerived, type SimRule, type PropValue } from './types'
import type { SimTemplate } from './templates'

const O = (type: string, name: string, x: number, y: number, w: number, h: number, props: Record<string, PropValue> = {}, bind: Record<string, string> = {}, extra: Partial<SimObject> = {}): SimObject => ({
  id: newId(), type, name, x, y, w, h, rotation: 0, visible: true, locked: false, draggable: false, props, bind, ...extra
})
const V = (name: string, label: string, value: number, min: number, max: number, step: number, unit = ''): SimVariable => ({ name, label, value, min, max, step, unit })
const D = (name: string, label: string, expr: string, unit = '', decimals = 2): SimDerived => ({ name, label, expr, unit, decimals })
const slider = (variable: string, label = ''): SimControl => ({ id: newId('c'), type: 'slider', label, variable, action: 'set', value: 0, options: [] })
const toggle = (variable: string, label: string): SimControl => ({ id: newId('c'), type: 'toggle', label, variable, action: 'set', value: 0, options: [] })
const select = (variable: string, label: string, options: [string, number][]): SimControl => ({ id: newId('c'), type: 'select', label, variable, action: 'set', value: 0, options: options.map(([l, v]) => ({ label: l, value: v })) })
const button = (action: SimControl['action'], label: string): SimControl => ({ id: newId('c'), type: 'button', label, variable: '', action, value: 0, options: [] })
const rule = (when: string, action: SimRule['action'], message = '', variable = '', expr = ''): SimRule => ({ id: newId('r'), when, action, variable, expr, message })
const graph = (name: string, x: number, y: number, w: number, h: number, title: string, more: Record<string, PropValue>): SimObject =>
  O('graph', name, x, y, w, h, { title, mode: 'time', x: 't', auto: true, maxPoints: 500, ...more })
const readout = (name: string, x: number, y: number, title: string, formula: string, unit: string, decimals = 2, w = 170): SimObject =>
  O('readout', name, x, y, w, 52, { title, formula, unit, decimals, color: '#1e3a8a', background: '#eff6ff' })
const text = (name: string, x: number, y: number, w: number, t: string, size = 14, extra: Record<string, PropValue> = {}): SimObject =>
  O('text', name, x, y, w, size * 2.2, { text: t, fontSize: size, color: '#0f172a', bold: false, align: 'center', background: '', decimals: 2, ...extra })
const when = (o: SimObject, visible: string): SimObject => ({ ...o, bind: { ...o.bind, visible } })
/** a light box with a coloured outline and a dark name (easy to read) */
const box = (name: string, x: number, y: number, w: number, h: number, fill: string, stroke: string, label: string): SimObject =>
  O('rect', name, x, y, w, h, { fill, stroke, strokeWidth: 2.5, radius: 10, label })
/** a bar standing on a base line: its height is a formula (for bar charts) */
const bar = (name: string, x: number, base: number, w: number, hFormula: string, fill: string, label = ''): SimObject =>
  O('rect', name, x, base - 50, w, 100, { fill, stroke: fill, strokeWidth: 0, radius: 3, label }, { h: `max(1, ${hFormula})`, y: `${base} - max(1, ${hFormula})/2` })
const still = { autoplay: false, speed: 1, showTime: false, showToolbar: false }
const running = { autoplay: true, speed: 1, showTime: false, showToolbar: true }

function doc(parts: Partial<SimDoc>): SimDoc {
  const d = emptyDoc()
  return { ...d, ...parts, stage: { ...d.stage, ...(parts.stage || {}) }, settings: { ...d.settings, ...(parts.settings || {}) } }
}

const GOODS: [string, string][] = [['Goats', '#fde68a'], ['Bananas', '#fef08a'], ['Salt', '#e2e8f0'], ['Cloth', '#ddd6fe']]
const goodsOptions = GOODS.map(([n], i) => [n, i + 1] as [string, number])

const INTEGRATION_STEPS = ['Preferential trade area', 'Free trade area', 'Customs union', 'Common market', 'Economic and monetary union', 'Political federation']
const INTEGRATION_FEATURES = [
  'Lower duty on some goods traded between members',
  'No duty at all on goods traded between members',
  'One common external tariff on goods from outside',
  'Workers, money (capital) and services move freely',
  'One currency, one central bank, shared economic policy',
  'One government for all the members'
]
const INTEGRATION_EXAMPLES = [
  "Preferential trade area: members cut, but do not remove, duty on some of each other's goods. Example: the PTA for Eastern and Southern Africa (1981), which became COMESA",
  'Free trade area: no duty between members, but each keeps its own duty on goods from outside. Examples: the COMESA Free Trade Area (2000), the African Continental Free Trade Area',
  'Customs union: a free trade area plus one common external tariff on goods from outside. Example: the EAC Customs Union (since 2005)',
  'Common market: a customs union where workers, money and services also move freely. Example: the EAC Common Market (since 2010)',
  'Economic and monetary union: a common market with one currency and one central bank. Example: the euro area. The EAC signed a protocol in 2013 to work towards one currency',
  'Political federation: the members join into one country with one government. This is the final aim of the EAC, not yet reached'
]

export const TRADE_TEMPLATES: SimTemplate[] = [
  {
    key: 'trade-barter', subject: 'geography', topic: 'Trade', title: 'Barter trade: double coincidence of wants',
    description: 'Exchange goods for goods with no money. Trade only happens when each trader has what the other wants.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#fefce8', grid: false, gridSize: 25 },
      variables: [
        V('aHas', 'Trader A has', 1, 1, 4, 1), V('aWants', 'Trader A wants', 3, 1, 4, 1),
        V('bHas', 'Trader B has', 3, 1, 4, 1), V('bWants', 'Trader B wants', 1, 1, 4, 1),
        V('qty', "B's goods given for one of A's", 4, 1, 10, 1)
      ],
      derived: [D('deal', 'Double coincidence of wants', 'aHas == bWants and bHas == aWants and aHas != bHas ? 1 : 0', '', 0)],
      objects: [
        box('traderA', 130, 120, 170, 110, '#ccfbf1', '#0f766e', 'Trader A'),
        box('traderB', 670, 120, 170, 110, '#ede9fe', '#7c3aed', 'Trader B'),
        ...GOODS.flatMap(([n], i) => [
          when(text(`aHasT${i}`, 130, 200, 200, `Has: ${n}`, 13, { bold: true }), `aHas == ${i + 1}`),
          when(text(`aWantT${i}`, 130, 225, 200, `Wants: ${n}`, 13), `aWants == ${i + 1}`),
          when(text(`bHasT${i}`, 670, 200, 200, `Has: ${n}`, 13, { bold: true }), `bHas == ${i + 1}`),
          when(text(`bWantT${i}`, 670, 225, 200, `Wants: ${n}`, 13), `bWants == ${i + 1}`)
        ]),
        // goods moving across while the deal goes on
        ...GOODS.flatMap(([n, col], i) => [
          when(O('rect', `aGood${i}`, 260, 95, 96, 34, { fill: col, stroke: '#0f172a', strokeWidth: 1.5, radius: 8, label: n }, { x: '230 + mod(t*90, 340)' }), `deal and aHas == ${i + 1}`),
          when(O('rect', `bGood${i}`, 540, 150, 96, 34, { fill: col, stroke: '#0f172a', strokeWidth: 1.5, radius: 8, label: n }, { x: '570 - mod(t*90, 340)' }), `deal and bHas == ${i + 1}`)
        ]),
        when(text('yes', 400, 270, 560, 'Trade happens: each has what the other wants. 1 of A\'s goods = {qty} of B\'s goods', 14, { bold: true, color: '#15803d' }), 'deal'),
        when(text('no', 400, 270, 560, 'No trade: there is no double coincidence of wants. Each must look for another trader', 14, { bold: true, color: '#b91c1c' }), 'not deal'),
        text('probs', 400, 370, 700, 'Problems of barter: needs a double coincidence of wants · no common measure of value ·\ngoods like a goat cannot be divided · hard to store wealth (food goes bad) · no deferred payment', 12, { background: '#ffffff' })
      ],
      controls: [
        select('aHas', 'Trader A has', goodsOptions), select('aWants', 'Trader A wants', goodsOptions),
        select('bHas', 'Trader B has', goodsOptions), select('bWants', 'Trader B wants', goodsOptions), slider('qty')
      ],
      settings: running
    })
  },
  {
    key: 'trade-visible-invisible', subject: 'geography', topic: 'Trade', title: 'Visible and invisible trade',
    description: 'Visible trade is in goods you can see and touch (coffee, fuel); invisible trade is in services (tourism, transport, insurance). Find the balances.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f8fafc', grid: false, gridSize: 25 },
      variables: [
        V('vX', 'Visible exports (coffee, gold, fish)', 2400, 0, 4000, 50, 'm US$'), V('vM', 'Visible imports (fuel, vehicles, machines)', 3200, 0, 4000, 50, 'm US$'),
        V('iX', 'Invisible exports (tourism, transport)', 1500, 0, 4000, 50, 'm US$'), V('iM', 'Invisible imports (freight, insurance)', 1200, 0, 4000, 50, 'm US$')
      ],
      derived: [
        D('bot', 'Balance of trade (visible)', 'vX - vM', 'm US$', 0), D('binv', 'Invisible balance', 'iX - iM', 'm US$', 0),
        D('btot', 'Visible + invisible balance', 'vX - vM + iX - iM', 'm US$', 0)
      ],
      objects: [
        box('home', 95, 135, 140, 170, '#ccfbf1', '#0f766e', 'Uganda'),
        box('world', 535, 135, 120, 170, '#e2e8f0', '#334155', 'Rest of world'),
        text('tVX', 320, 62, 290, 'Goods out: visible exports', 12, { bold: true, color: '#15803d' }),
        O('arrow', 'aVX', 320, 80, 280, 20, { color: '#15803d', width: 3, flow: true }, { flowSpeed: '10 + vX/40' }),
        text('tVM', 320, 106, 290, 'Goods in: visible imports', 12, { bold: true, color: '#b91c1c' }),
        O('arrow', 'aVM', 320, 124, 280, 20, { color: '#b91c1c', width: 3, flow: true }, { flowSpeed: '10 + vM/40' }, { rotation: 180 }),
        text('tIX', 320, 150, 290, 'Visitors and users of our services: invisible exports', 12, { bold: true, color: '#15803d' }),
        O('arrow', 'aIX', 320, 168, 280, 20, { color: '#16a34a', width: 3, flow: true }, { flowSpeed: '10 + iX/40' }, { rotation: 180 }),
        text('tIM', 320, 194, 290, 'Services bought abroad: invisible imports', 12, { bold: true, color: '#b91c1c' }),
        O('arrow', 'aIM', 320, 212, 280, 20, { color: '#dc2626', width: 3, flow: true }, { flowSpeed: '10 + iM/40' }),
        text('arrowsNote', 320, 240, 300, 'Money for each moves the other way', 10, { color: '#475569' }),
        bar('bVX', 70, 410, 60, 'vX*0.035', '#15803d'), bar('bVM', 140, 410, 60, 'vM*0.035', '#b91c1c'),
        bar('bIX', 230, 410, 60, 'iX*0.035', '#4ade80'), bar('bIM', 300, 410, 60, 'iM*0.035', '#f87171'),
        text('lVX', 70, 428, 70, 'Visible X', 11, { bold: true }), text('lVM', 140, 428, 70, 'Visible M', 11, { bold: true }),
        text('lIX', 230, 428, 70, 'Invisible X', 11, { bold: true }), text('lIM', 300, 428, 70, 'Invisible M', 11, { bold: true }),
        readout('botBox', 700, 70, 'Balance of trade (goods)', 'bot', 'm US$', 0, 180),
        readout('binvBox', 700, 140, 'Invisible balance (services)', 'binv', 'm US$', 0, 180),
        readout('totBox', 700, 210, 'Both together', 'btot', 'm US$', 0, 180),
        when(text('fav', 560, 300, 400, 'Balance of trade is favourable (surplus): exports of goods are more than imports', 12, { bold: true, color: '#15803d' }), 'bot > 0'),
        when(text('unfav', 560, 300, 400, 'Balance of trade is unfavourable (deficit): imports of goods are more than exports', 12, { bold: true, color: '#b91c1c' }), 'bot < 0'),
        when(text('even', 560, 300, 400, 'Balance of trade is even: goods out = goods in', 12, { bold: true }), 'bot == 0'),
        text('n', 560, 370, 400, 'Invisible earnings can cover a deficit in visible trade.\nExample figures in millions of US dollars a year: change them.', 11)
      ],
      controls: [slider('vX'), slider('vM'), slider('iX'), slider('iM')],
      settings: running
    })
  },
  {
    key: 'trade-terms', subject: 'geography', topic: 'Trade', title: 'Terms of trade: coffee for tractors',
    description: 'Terms of trade = export price index ÷ import price index × 100. When coffee prices fall, more bags must be sold to buy one tractor.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#fffbeb', grid: false, gridSize: 25 },
      variables: [
        V('cp', 'Price of a bag of coffee (export)', 150, 50, 300, 5, 'US$'), V('tp', 'Price of a tractor (import)', 30000, 15000, 60000, 500, 'US$'),
        V('cp0', 'Coffee price in the base year', 150, 50, 300, 5, 'US$'), V('tp0', 'Tractor price in the base year', 30000, 15000, 60000, 500, 'US$')
      ],
      derived: [
        D('pxi', 'Export price index', 'cp/cp0*100', '', 0), D('pmi', 'Import price index', 'tp/tp0*100', '', 0),
        D('tot', 'Terms of trade', 'pxi/pmi*100', '', 0), D('bags', 'Bags for one tractor', 'tp/cp', 'bags', 0), D('bags0', 'Bags in the base year', 'tp0/cp0', 'bags', 0)
      ],
      objects: [
        text('title', 210, 40, 380, 'Bags of coffee Uganda sells to buy one tractor', 14, { bold: true }),
        bar('bBase', 130, 380, 110, 'min(300, bags0*0.8)', '#d6a35c'),
        bar('bNow', 290, 380, 110, 'min(300, bags*0.8)', '#a16207'),
        text('lBase', 130, 400, 140, 'Base year: {round(bags0)} bags', 12, { bold: true }),
        text('lNow', 290, 400, 140, 'Now: {round(bags)} bags', 12, { bold: true }),
        readout('pxBox', 640, 60, 'Export price index', 'pxi', '', 0, 200),
        readout('pmBox', 640, 125, 'Import price index', 'pmi', '', 0, 200),
        readout('totBox', 640, 190, 'Terms of trade (Px ÷ Pm × 100)', 'tot', '', 0, 200),
        when(text('good', 640, 260, 260, 'Above 100: favourable (improved). Each export buys more imports', 12, { bold: true, color: '#15803d' }), 'tot > 100.5'),
        when(text('bad', 640, 260, 260, 'Below 100: unfavourable (worsened). Each export buys fewer imports', 12, { bold: true, color: '#b91c1c' }), 'tot < 99.5'),
        when(text('same', 640, 260, 260, 'About 100: no change since the base year', 12, { bold: true }), 'tot >= 99.5 and tot <= 100.5'),
        text('n', 640, 345, 280, 'Countries that export raw materials (coffee, cotton, tea) and import manufactured goods often suffer worsening terms of trade', 11)
      ],
      controls: [slider('cp'), slider('tp'), slider('cp0'), slider('tp0')],
      settings: still
    })
  },
  {
    key: 'trade-chain-distribution', subject: 'geography', topic: 'Trade', title: 'Home trade: the chain of distribution',
    description: 'Goods pass from the producer to the wholesaler, the retailer and the consumer. Each middleman adds a mark-up to the price.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f0fdf4', grid: false, gridSize: 25 },
      variables: [
        V('pc', "Producer's price for one item", 1000, 200, 5000, 50, 'UGX'), V('wm', "Wholesaler's mark-up", 20, 0, 60, 1, '%'),
        V('rm', "Retailer's mark-up", 25, 0, 60, 1, '%'), V('direct', 'Producer sells straight to consumers', 0, 0, 1, 1),
        V('dm', "Producer's own selling costs (when selling direct)", 15, 0, 60, 1, '%')
      ],
      derived: [
        D('wp', 'Wholesale price', 'pc*(1 + wm/100)', 'UGX', 0),
        D('rp', 'Price the consumer pays', 'direct ? pc*(1 + dm/100) : pc*(1 + wm/100)*(1 + rm/100)', 'UGX', 0),
        D('added', 'Added to the producer\'s price', 'rp - pc', 'UGX', 0)
      ],
      objects: [
        box('prod', 90, 140, 130, 80, '#dcfce7', '#15803d', 'Producer'),
        box('whole', 310, 140, 130, 80, '#e0f2fe', '#0369a1', 'Wholesaler'),
        box('retail', 530, 140, 130, 80, '#ede9fe', '#7c3aed', 'Retailer'),
        box('cons', 730, 140, 110, 80, '#ffedd5', '#b45309', 'Consumer'),
        when(O('arrow', 'a1', 200, 140, 80, 20, { color: '#0f172a', width: 3, flow: true }), 'not direct'),
        when(O('arrow', 'a2', 420, 140, 80, 20, { color: '#0f172a', width: 3, flow: true }), 'not direct'),
        when(O('arrow', 'a3', 632, 140, 64, 20, { color: '#0f172a', width: 3, flow: true }), 'not direct'),
        when(O('arrow', 'aDirect', 410, 245, 600, 20, { color: '#15803d', width: 3, flow: true, label: 'Sold direct: no middlemen' }), 'direct'),
        when(O('rect', 'dimW', 310, 140, 130, 80, { fill: '#f1f5f9', stroke: '#cbd5e1', strokeWidth: 2, radius: 10, label: '(not used)' }), 'direct'),
        when(O('rect', 'dimR', 530, 140, 130, 80, { fill: '#f1f5f9', stroke: '#cbd5e1', strokeWidth: 2, radius: 10, label: '(not used)' }), 'direct'),
        text('pP', 90, 200, 130, '{round(pc)} UGX', 13, { bold: true }),
        when(text('pW', 310, 200, 130, '{round(wp)} UGX', 13, { bold: true }), 'not direct'),
        when(text('pR', 530, 200, 130, '{round(rp)} UGX', 13, { bold: true }), 'not direct'),
        text('pC', 730, 200, 130, '{round(rp)} UGX', 13, { bold: true, color: '#b45309' }),
        bar('barP', 250, 425, 100, '70', '#86efac', 'Producer'),
        bar('barC', 380, 425, 100, 'min(160, 70*rp/pc)', '#fdba74', 'Consumer'),
        readout('addBox', 620, 300, 'Added on the way', 'added', 'UGX', 0, 220),
        readout('pctBox', 620, 365, 'Rise on the producer\'s price', 'added/pc*100', '%', 0, 220),
        text('n', 400, 60, 700, 'Wholesalers buy in bulk, store, transport and break bulk; retailers sell in small amounts near the consumer', 12)
      ],
      controls: [slider('pc'), slider('wm'), slider('rm'), toggle('direct', 'Sell direct (no middlemen)'), slider('dm')],
      settings: running
    })
  },
  {
    key: 'trade-import-duty', subject: 'geography', topic: 'Trade', title: 'Protecting home industry: import duty',
    description: 'A country buys at the world price and imports what home producers do not make. A duty (tariff) raises the price, cuts imports and helps local producers.',
    build: () => doc({
      variables: [V('pw', 'World price', 5, 1, 12, 0.5), V('duty', 'Import duty per item', 2, 0, 8, 0.5), V('a', 'Demand: highest price', 18, 12, 20, 0.5), V('c', 'Home supply: lowest price', 2, 0, 6, 0.5)],
      derived: [D('ph', 'Price at home with the duty', 'pw + duty', '', 1)],
      objects: [
        O('cartesian', 'market', 300, 225, 540, 410, { xMin: 0, xMax: 20, yMin: 0, yMax: 20, xLabel: 'Quantity (sugar, tonnes)', yLabel: 'Price' }),
        O('demand', 'D', 0, 0, 14, 14, { plane: 'market', slope: 1, name: 'Home demand', color: '#2563eb' }, { intercept: 'a' }),
        O('supply', 'S', 0, 0, 14, 14, { plane: 'market', slope: 1, name: 'Home supply', color: '#dc2626' }, { intercept: 'c' }),
        O('priceline', 'world', 0, 0, 14, 14, { plane: 'market', demand: 'D', supply: 'S', name: 'World price', color: '#94a3b8', showGap: false }, { price: 'pw' }),
        O('priceline', 'withDuty', 0, 0, 14, 14, { plane: 'market', demand: 'D', supply: 'S', name: 'With duty', color: '#7c3aed', showGap: true }, { price: 'ph' }),
        readout('impBox', 680, 50, 'Imports now', 'withDuty.shortage', '', 1, 200),
        readout('imp0Box', 680, 110, 'Imports with no duty', 'world.shortage', '', 1, 200),
        readout('homeBox', 680, 170, 'Made at home now', 'withDuty.qs', '', 1, 200),
        readout('revBox', 680, 230, 'Duty collected by government', 'duty*withDuty.shortage', '', 1, 200),
        text('n', 680, 330, 220, 'The gap between home supply and demand is filled by imports. Other barriers: quotas, bans, exchange control', 11)
      ],
      controls: [slider('pw'), slider('duty'), slider('a'), slider('c')],
      settings: still
    })
  },
  {
    key: 'trade-comparative-advantage', subject: 'geography', topic: 'Trade', title: 'Why countries trade: comparative advantage',
    description: 'Uganda and Kenya each grow coffee and tea. If each specialises in what it gives up least to make, and they trade, there is more of both.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f8fafc', grid: false, gridSize: 25 },
      variables: [
        V('uc', 'Uganda: coffee per worker', 4, 1, 10, 1, 'bags'), V('ut', 'Uganda: tea per worker', 2, 1, 10, 1, 'bags'),
        V('kc', 'Kenya: coffee per worker', 2, 1, 10, 1, 'bags'), V('kt', 'Kenya: tea per worker', 3, 1, 10, 1, 'bags'),
        V('spec', 'Specialise and trade', 1, 0, 1, 1)
      ],
      derived: [
        D('ocU', "Uganda's cost of 1 coffee (in tea)", 'ut/uc', 'tea', 2), D('ocK', "Kenya's cost of 1 coffee (in tea)", 'kt/kc', 'tea', 2),
        D('uCoffee', 'Uganda makes (in coffee)', 'spec ? (ocU <= ocK ? 100 : 0) : 50', 'workers', 0),
        D('kCoffee', 'Kenya makes (in coffee)', 'spec ? (ocU <= ocK ? 0 : 100) : 50', 'workers', 0),
        D('coffee', 'Coffee made by both', 'uCoffee*uc + kCoffee*kc', 'bags', 0),
        D('tea', 'Tea made by both', '(100 - uCoffee)*ut + (100 - kCoffee)*kt', 'bags', 0),
        D('coffee0', 'Coffee with no specialising', '50*uc + 50*kc', 'bags', 0),
        D('tea0', 'Tea with no specialising', '50*ut + 50*kt', 'bags', 0)
      ],
      objects: [
        text('hd', 220, 30, 420, 'Each country has 100 workers', 14, { bold: true }),
        box('ug', 120, 95, 180, 70, '#ffedd5', '#b45309', 'Uganda'),
        box('ke', 330, 95, 180, 70, '#dcfce7', '#15803d', 'Kenya'),
        text('ugW', 120, 150, 200, '{uCoffee} on coffee · {100 - uCoffee} on tea', 11),
        text('keW', 330, 150, 200, '{kCoffee} on coffee · {100 - kCoffee} on tea', 11),
        bar('bC0', 90, 400, 60, 'min(180, coffee0*0.25)', '#d6a35c'), bar('bC1', 160, 400, 60, 'min(180, coffee*0.25)', '#78350f'),
        bar('bT0', 290, 400, 60, 'min(180, tea0*0.25)', '#86efac'), bar('bT1', 360, 400, 60, 'min(180, tea*0.25)', '#15803d'),
        text('lC', 125, 422, 150, 'Coffee: {coffee0} → {coffee}', 12, { bold: true }),
        text('lT', 325, 422, 150, 'Tea: {tea0} → {tea}', 12, { bold: true }),
        text('key', 225, 195, 360, 'Light bars: no specialising · dark bars: now', 11, { color: '#475569' }),
        readout('ocUBox', 660, 60, "Uganda: tea given up for 1 coffee", 'ocU', '', 2, 230),
        readout('ocKBox', 660, 125, "Kenya: tea given up for 1 coffee", 'ocK', '', 2, 230),
        when(text('cmpU', 660, 195, 260, 'Uganda gives up less tea for coffee: it has the comparative advantage in coffee, Kenya in tea', 12, { bold: true, color: '#b45309' }), 'ocU < ocK'),
        when(text('cmpK', 660, 195, 260, 'Kenya gives up less tea for coffee: it has the comparative advantage in coffee, Uganda in tea', 12, { bold: true, color: '#15803d' }), 'ocU > ocK'),
        when(text('cmpE', 660, 195, 260, 'Same costs: no gain from specialising', 12, { bold: true }), 'ocU == ocK'),
        readout('gC', 660, 290, 'Extra coffee', 'coffee - coffee0', 'bags', 0, 230),
        readout('gT', 660, 355, 'Extra tea', 'tea - tea0', 'bags', 0, 230)
      ],
      controls: [toggle('spec', 'Specialise and trade'), slider('uc'), slider('ut'), slider('kc'), slider('kt')],
      settings: still
    })
  },
  {
    key: 'trade-exchange-rate', subject: 'geography', topic: 'Trade', title: 'Exchange rates and trade',
    description: 'When the shilling falls (more shillings for a dollar), exports become cheaper for foreign buyers and imports dearer at home.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f0f9ff', grid: false, gridSize: 25 },
      variables: [
        V('rate', 'Shillings for one US dollar', 3700, 2500, 5000, 50, 'UGX'), V('rate0', 'Last year\'s rate', 3700, 2500, 5000, 50, 'UGX'),
        V('kgPrice', 'Price of 1 kg of coffee in Uganda', 9000, 3000, 20000, 100, 'UGX'), V('carUsd', 'Price of an imported car abroad', 8000, 2000, 30000, 100, 'US$')
      ],
      derived: [
        D('coffeeUsd', 'Coffee price to a foreign buyer', 'kgPrice/rate', 'US$', 2), D('coffeeUsd0', 'Last year', 'kgPrice/rate0', 'US$', 2),
        D('carUgx', 'Car price in Uganda', 'carUsd*rate/1000000', 'm UGX', 1), D('carUgx0', 'Last year', 'carUsd*rate0/1000000', 'm UGX', 1),
        D('change', 'Change in the shilling', '(rate0/rate - 1)*100', '%', 1)
      ],
      objects: [
        text('hC', 180, 40, 320, 'Ugandan coffee abroad (US$ per kg)', 13, { bold: true }),
        bar('c0', 120, 360, 80, 'min(290, coffeeUsd0*45)', '#d6a35c'), bar('c1', 240, 360, 80, 'min(290, coffeeUsd*45)', '#78350f'),
        text('lc0', 120, 380, 110, 'Last year {roundto(coffeeUsd0, 2)}', 11, { bold: true }), text('lc1', 240, 380, 110, 'Now {roundto(coffeeUsd, 2)}', 11, { bold: true }),
        text('hM', 470, 40, 300, 'Imported car in Uganda (million UGX)', 13, { bold: true }),
        bar('m0', 420, 360, 80, 'min(290, carUgx0*4)', '#94a3b8'), bar('m1', 540, 360, 80, 'min(290, carUgx*4)', '#334155'),
        text('lm0', 420, 380, 110, 'Last year {roundto(carUgx0, 1)}', 11, { bold: true }), text('lm1', 540, 380, 110, 'Now {roundto(carUgx, 1)}', 11, { bold: true }),
        readout('chBox', 710, 80, 'Shilling rose (+) or fell (-)', 'change', '%', 1, 170),
        when(text('dep', 710, 200, 170, 'Shilling fell (depreciated): exports cheaper abroad, so more are sold; imports dearer', 12, { bold: true, color: '#b45309' }), 'rate > rate0'),
        when(text('app', 710, 200, 170, 'Shilling rose (appreciated): exports dearer abroad; imports cheaper at home', 12, { bold: true, color: '#1d4ed8' }), 'rate < rate0'),
        when(text('nochg', 710, 200, 170, 'Same rate as last year', 12, { bold: true }), 'rate == rate0'),
        text('n', 400, 420, 700, 'Move "Shillings for one US dollar" away from last year\'s rate and compare the bars', 12, { color: '#475569' })
      ],
      controls: [slider('rate'), slider('rate0'), slider('kgPrice'), slider('carUsd')],
      settings: still
    })
  },
  {
    key: 'trade-transport-cost', subject: 'geography', topic: 'Trade', title: 'Moving goods for trade: road, rail or water',
    description: 'Each way of transport has a fixed cost (loading, terminals) and a cost per kilometre. Road is cheapest for short trips, rail and water for long ones.',
    build: () => doc({
      variables: [
        V('dist', 'Distance', 500, 0, 2000, 10, 'km'),
        V('rdF', 'Road: fixed cost', 5, 0, 60, 1, 'US$/t'), V('rdK', 'Road: cost per km', 0.1, 0.01, 0.3, 0.01, 'US$/t'),
        V('rlF', 'Rail: fixed cost', 20, 0, 60, 1, 'US$/t'), V('rlK', 'Rail: cost per km', 0.05, 0.01, 0.3, 0.01, 'US$/t'),
        V('wtF', 'Water: fixed cost', 40, 0, 80, 1, 'US$/t'), V('wtK', 'Water: cost per km', 0.02, 0.005, 0.3, 0.005, 'US$/t')
      ],
      derived: [
        D('cRoad', 'Cost by road', 'rdF + rdK*dist', 'US$ a tonne', 0), D('cRail', 'Cost by rail', 'rlF + rlK*dist', 'US$ a tonne', 0), D('cWater', 'Cost by water', 'wtF + wtK*dist', 'US$ a tonne', 0),
        D('best', 'Cheapest (1 road, 2 rail, 3 water)', 'cRoad <= cRail and cRoad <= cWater ? 1 : (cRail <= cWater ? 2 : 3)', '', 0)
      ],
      objects: [
        O('cartesian', 'pl', 310, 225, 580, 410, { xMin: 0, xMax: 2000, yMin: 0, yMax: 250, f1: 'rdF + rdK*x', fc1: '#dc2626', fl1: 'Road', f2: 'rlF + rlK*x', fc2: '#2563eb', fl2: 'Rail', f3: 'wtF + wtK*x', fc3: '#0891b2', fl3: 'Water', xLabel: 'Distance (km)', yLabel: 'Cost (US$ a tonne)' }),
        O('point', 'onRoad', 0, 0, 14, 14, { plane: 'pl', name: '', color: '#dc2626', showCoords: false, size: 5 }, { px: 'dist', py: 'cRoad' }),
        O('point', 'onRail', 0, 0, 14, 14, { plane: 'pl', name: '', color: '#2563eb', showCoords: false, size: 5 }, { px: 'dist', py: 'cRail' }),
        O('point', 'onWater', 0, 0, 14, 14, { plane: 'pl', name: '', color: '#0891b2', showCoords: false, size: 5 }, { px: 'dist', py: 'cWater' }),
        readout('rdBox', 700, 50, 'By road', 'cRoad', 'US$/t', 0, 170),
        readout('rlBox', 700, 110, 'By rail', 'cRail', 'US$/t', 0, 170),
        readout('wtBox', 700, 170, 'By water', 'cWater', 'US$/t', 0, 170),
        when(text('bRoad', 700, 240, 180, 'Cheapest here: ROAD', 14, { bold: true, color: '#dc2626' }), 'best == 1'),
        when(text('bRail', 700, 240, 180, 'Cheapest here: RAIL', 14, { bold: true, color: '#2563eb' }), 'best == 2'),
        when(text('bWater', 700, 240, 180, 'Cheapest here: WATER', 14, { bold: true, color: '#0891b2' }), 'best == 3'),
        text('n', 700, 330, 190, 'Water needs a lake, river or sea route (e.g. Lake Victoria). Example costs: change them to compare', 11)
      ],
      controls: [slider('dist'), slider('rdF'), slider('rdK'), slider('rlF'), slider('rlK'), slider('wtF'), slider('wtK')],
      settings: still
    })
  },
  {
    key: 'trade-bloc-eac', subject: 'geography', topic: 'Trade', title: 'Trade blocs: the East African Community',
    description: 'Members of a customs union trade with no duty between them and share a common external tariff. See trade creation and trade diversion.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f8fafc', grid: false, gridSize: 25 },
      variables: [
        V('pKe', 'Price of sugar from Kenya (EAC member)', 900, 500, 1500, 10, 'US$/t'), V('pOut', 'Price from outside the EAC', 800, 500, 1500, 10, 'US$/t'),
        V('cet', 'Common external tariff', 25, 0, 100, 1, '%'), V('member', 'Uganda is in the EAC customs union', 1, 0, 1, 1)
      ],
      derived: [
        D('lKe', 'Cost in Uganda: from Kenya', 'member ? pKe : pKe*(1 + cet/100)', 'US$/t', 0),
        D('lOut', 'Cost in Uganda: from outside', 'pOut*(1 + cet/100)', 'US$/t', 0),
        D('buyKe', 'Uganda buys from Kenya', 'lKe <= lOut ? 1 : 0', '', 0)
      ],
      objects: [
        box('ugB', 400, 110, 150, 70, '#ccfbf1', '#0f766e', 'Uganda'),
        box('keB', 130, 300, 170, 70, '#dcfce7', '#15803d', 'Kenya (EAC)'),
        box('outB', 670, 300, 170, 70, '#e2e8f0', '#475569', 'Outside the EAC'),
        when(O('arrow', 'fromKe', 265, 205, 200, 22, { color: '#15803d', width: 4, flow: true }, {}, { rotation: -35 }), 'buyKe'),
        when(O('arrow', 'fromOut', 535, 205, 200, 22, { color: '#475569', width: 4, flow: true }, {}, { rotation: -145 }), 'not buyKe'),
        text('pk', 130, 360, 220, 'Costs Uganda {round(lKe)} US$/t', 12, { bold: true }),
        text('po', 670, 360, 220, 'Costs Uganda {round(lOut)} US$/t', 12, { bold: true }),
        when(text('nd', 130, 385, 220, 'No duty inside the EAC', 11, { color: '#15803d' }), 'member'),
        text('dd', 670, 385, 220, 'Price + {cet}% external tariff', 11),
        when(text('div', 400, 32, 720, 'Trade diversion: Uganda buys from Kenya although the outside seller is cheaper, because of the tariff', 14, { bold: true, color: '#b45309' }), 'member and buyKe and pKe > pOut'),
        when(text('cre', 400, 32, 720, 'Trade creation: free trade inside the bloc lets Uganda buy from the cheapest seller, Kenya', 14, { bold: true, color: '#15803d' }), 'member and buyKe and pKe <= pOut'),
        when(text('outside', 400, 32, 720, 'Uganda buys from outside the EAC: cheaper even after the tariff', 14, { bold: true }), 'not buyKe'),
        when(text('notM', 400, 32, 720, 'Not a member: the same tariff on Kenyan goods too', 14, { bold: true }), 'not member and buyKe'),
        text('n', 400, 430, 760, 'EAC members: Kenya, Uganda, Tanzania, Rwanda, Burundi, South Sudan, DR Congo, Somalia · a common market lets people, goods and money move freely', 10, { color: '#475569' })
      ],
      controls: [toggle('member', 'In the EAC customs union'), slider('pKe'), slider('pOut'), slider('cet')],
      settings: running
    })
  },
  {
    key: 'trade-exports-imports-goods', subject: 'geography', topic: 'Trade', title: 'Exports and imports: what goes out and what comes in',
    description: 'Uganda sells coffee, gold, fish and tea abroad (exports) and buys petroleum, machinery, vehicles and medicines (imports). Change each and see the totals and the balance.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f8fafc', grid: false, gridSize: 25 },
      variables: [V('cof', 'Export: coffee', 1000, 0, 3000, 50, 'm US$'), V('gold', 'Export: gold', 1500, 0, 3000, 50, 'm US$'), V('fish', 'Export: fish', 200, 0, 3000, 50, 'm US$'), V('tea', 'Export: tea', 100, 0, 3000, 50, 'm US$'), V('fuel', 'Import: petroleum', 1500, 0, 3000, 50, 'm US$'), V('mach', 'Import: machinery', 1200, 0, 3000, 50, 'm US$'), V('veh', 'Import: vehicles', 600, 0, 3000, 50, 'm US$'), V('med', 'Import: medicines', 300, 0, 3000, 50, 'm US$')],
      derived: [
        D('totX', 'Total exports', 'cof + gold + fish + tea', 'm US$', 0), D('totM', 'Total imports', 'fuel + mach + veh + med', 'm US$', 0),
        D('bal', 'Balance of trade', 'cof + gold + fish + tea - (fuel + mach + veh + med)', 'm US$', 0),
        D('topShare', 'Share of the biggest export', 'totX > 0 ? max(cof, gold, fish, tea)/totX*100 : 0', '%', 0)
      ],
      objects: [
        text('hX', 200, 22, 360, 'EXPORTS: goods sold abroad (money comes in)', 13, { bold: true, color: '#15803d' }),
        text('hM', 600, 22, 360, 'IMPORTS: goods bought abroad (money goes out)', 13, { bold: true, color: '#b91c1c' }),
        readout('xBox', 140, 75, 'Total exports', 'totX', 'm US$', 0, 190),
        readout('balBox', 400, 75, 'Balance (exports - imports)', 'bal', 'm US$', 0, 220),
        readout('mBox', 660, 75, 'Total imports', 'totM', 'm US$', 0, 190),
        O('rect', 'divider', 400, 260, 2, 230, { fill: '#cbd5e1', strokeWidth: 0, radius: 0 }),
        bar('b_cof', 80, 370, 60, 'min(250, cof*0.08)', '#78350f'),
        text('l_cof', 80, 395, 78, 'Coffee\n{cof}', 11, { bold: true }),
        bar('b_gold', 160, 370, 60, 'min(250, gold*0.08)', '#ca8a04'),
        text('l_gold', 160, 395, 78, 'Gold\n{gold}', 11, { bold: true }),
        bar('b_fish', 240, 370, 60, 'min(250, fish*0.08)', '#0369a1'),
        text('l_fish', 240, 395, 78, 'Fish\n{fish}', 11, { bold: true }),
        bar('b_tea', 320, 370, 60, 'min(250, tea*0.08)', '#15803d'),
        text('l_tea', 320, 395, 78, 'Tea\n{tea}', 11, { bold: true }),
        bar('b_fuel', 480, 370, 60, 'min(250, fuel*0.08)', '#b91c1c'),
        text('l_fuel', 480, 395, 78, 'Petroleum\n{fuel}', 11, { bold: true }),
        bar('b_mach', 560, 370, 60, 'min(250, mach*0.08)', '#7c3aed'),
        text('l_mach', 560, 395, 78, 'Machinery\n{mach}', 11, { bold: true }),
        bar('b_veh', 640, 370, 60, 'min(250, veh*0.08)', '#334155'),
        text('l_veh', 640, 395, 78, 'Vehicles\n{veh}', 11, { bold: true }),
        bar('b_med', 720, 370, 60, 'min(250, med*0.08)', '#db2777'),
        text('l_med', 720, 395, 78, 'Medicines\n{med}', 11, { bold: true }),
        when(text('surplus', 400, 438, 760, 'Surplus: exports earn more than imports cost. The biggest export is {round(topShare)}% of all exports', 12, { bold: true, color: '#15803d' }), 'bal >= 0'),
        when(text('deficit', 400, 438, 760, 'Deficit: imports cost more than exports earn. The biggest export is {round(topShare)}% of all exports', 12, { bold: true, color: '#b91c1c' }), 'bal < 0')
      ],
      controls: [slider('cof'), slider('gold'), slider('fish'), slider('tea'), slider('fuel'), slider('mach'), slider('veh'), slider('med')],
      settings: still
    })
  },
  {
    key: 'trade-exports-imports-years', subject: 'geography', topic: 'Trade', title: 'Exports and imports over the years',
    description: 'Exports and imports each grow by a percentage every year. Watch the trade gap widen or close, and when exports catch up.',
    build: () => doc({
      variables: [
        V('x0', 'Exports this year', 3000, 500, 8000, 100, 'm US$'), V('m0', 'Imports this year', 4500, 500, 8000, 100, 'm US$'),
        V('gx', 'Exports grow each year', 8, -5, 20, 0.5, '%'), V('gm', 'Imports grow each year', 5, -5, 20, 0.5, '%')
      ],
      derived: [
        D('xNow', 'Exports', 'x0*(1 + gx/100)^t', 'm US$', 0), D('mNow', 'Imports', 'm0*(1 + gm/100)^t', 'm US$', 0),
        D('gap', 'Exports - imports', 'x0*(1 + gx/100)^t - m0*(1 + gm/100)^t', 'm US$', 0),
        D('catchUp', 'Years until exports catch up', 'x0 >= m0 ? 0 : (gx > gm ? ln(m0/x0)/ln((1 + gx/100)/(1 + gm/100)) : -1)', 'years', 1)
      ],
      objects: [
        graph('trend', 320, 230, 600, 400, 'Exports and imports (m US$)', { y1: 'xNow', n1: 'Exports', c1: '#15803d', y2: 'mNow', n2: 'Imports', c2: '#b91c1c', y3: 'gap', n3: 'Exports - imports', c3: '#2563eb', xLabel: 'Years', yLabel: 'm US$' }),
        readout('xBox', 710, 50, 'Exports', 'xNow', 'm US$', 0, 170),
        readout('mBox', 710, 115, 'Imports', 'mNow', 'm US$', 0, 170),
        readout('gBox', 710, 180, 'Exports - imports', 'gap', 'm US$', 0, 170),
        when(readout('cBox', 710, 245, 'Exports catch up after', 'catchUp', 'years', 1, 170), 'catchUp > 0'),
        when(text('never', 710, 245, 170, 'Exports never catch up while imports grow as fast or faster', 11, { bold: true, color: '#b91c1c' }), 'catchUp < 0'),
        text('n', 710, 340, 170, 'Press Play. Years run along the bottom (20 years)', 11, { color: '#475569' })
      ],
      controls: [slider('x0'), slider('m0'), slider('gx'), slider('gm'), button('reset', 'Start again')],
      settings: { autoplay: false, speed: 2, showTime: true, showToolbar: true },
      rules: [rule('t >= 20', 'pause')]
    })
  },
  {
    key: 'trade-primary-exports', subject: 'geography', topic: 'Trade', title: 'Depending on raw exports: coffee earnings',
    description: 'World prices of raw coffee rise and fall, so export earnings rise and fall too. Processing coffee at home adds value and earns more.',
    build: () => doc({
      variables: [
        V('vol', 'Bags exported a year', 6, 1, 12, 0.5, 'million'), V('wp', 'Average world price', 150, 50, 300, 5, 'US$ a bag'),
        V('swing', 'How much the price goes up and down', 30, 0, 60, 1, '%'), V('proc', 'Share processed (roasted) at home', 20, 0, 100, 5, '%'),
        V('uplift', 'Extra value when processed', 100, 0, 300, 10, '%')
      ],
      derived: [
        D('price', 'World price now', 'wp*(1 + swing/100*sin(t*0.9))', 'US$ a bag', 0),
        D('earn', 'Export earnings', 'vol*wp*(1 + swing/100*sin(t*0.9))*(1 + proc/100*uplift/100)', 'm US$', 0),
        D('earnRaw', 'Earnings if all sold raw', 'vol*wp*(1 + swing/100*sin(t*0.9))', 'm US$', 0)
      ],
      objects: [
        graph('earnG', 320, 230, 600, 400, 'Coffee export earnings (m US$)', { y1: 'earn', n1: 'Earnings', c1: '#78350f', y2: 'earnRaw', n2: 'If all sold raw', c2: '#d6a35c', xLabel: 'Time', yLabel: 'm US$' }),
        readout('pBox', 710, 50, 'World price now', 'price', 'US$/bag', 0, 170),
        readout('eBox', 710, 115, 'Earnings now', 'earn', 'm US$', 0, 170),
        readout('aBox', 710, 180, 'Extra from processing', 'earn - earnRaw', 'm US$', 0, 170),
        text('n', 710, 300, 180, 'Problems of raw (primary) exports: prices go up and down, low value, few jobs added. Processing, and selling many kinds of goods, help', 11)
      ],
      controls: [slider('vol'), slider('wp'), slider('swing'), slider('proc'), slider('uplift'), button('reset', 'Start again')],
      settings: { autoplay: true, speed: 1, showTime: false, showToolbar: true },
      rules: [rule('t >= 30', 'pause')]
    })
  },
  {
    key: 'trade-import-substitution', subject: 'geography', topic: 'Trade', title: 'Import substitution: making at home what we import',
    description: 'Build local factories to make goods the country now imports (like sugar). Imports fall, foreign money is saved, and any extra can be exported.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f0fdf4', grid: false, gridSize: 25 },
      variables: [
        V('need', 'Sugar the country uses a year', 400, 100, 600, 10, 'thousand t'), V('made', 'Made in local factories', 250, 0, 700, 10, 'thousand t'),
        V('wPrice', 'World price of sugar', 600, 300, 1000, 10, 'US$ a tonne')
      ],
      derived: [
        D('home', 'Home-made sugar used at home', 'min(made, need)', 'thousand t', 0), D('imp', 'Imported', 'max(0, need - made)', 'thousand t', 0),
        D('extra', 'Extra to export', 'max(0, made - need)', 'thousand t', 0),
        D('spent', 'Foreign money spent on imports', 'max(0, need - made)*wPrice/1000', 'm US$', 1),
        D('saved', 'Foreign money saved', 'min(made, need)*wPrice/1000', 'm US$', 1),
        D('earned', 'Earned from exporting the extra', 'max(0, made - need)*wPrice/1000', 'm US$', 1)
      ],
      objects: [
        text('h', 220, 30, 400, 'Where the country gets its sugar', 14, { bold: true }),
        bar('bHome', 160, 400, 120, 'home*0.45', '#16a34a', 'Made at home'),
        O('rect', 'bImp', 160, 200, 120, 100, { fill: '#f87171', stroke: '#f87171', strokeWidth: 0, radius: 3, label: 'Imported' }, { h: 'max(1, imp*0.45)', y: '400 - home*0.45 - max(1, imp*0.45)/2', visible: 'imp > 0' }),
        when(bar('bExtra', 330, 400, 100, 'extra*0.45', '#0ea5e9', 'Exported'), 'extra > 0'),
        text('lNeed', 160, 422, 220, 'Uses {need} thousand t', 12, { bold: true }),
        when(text('lExtra', 330, 422, 160, 'Extra {extra} thousand t', 12, { bold: true }), 'extra > 0'),
        readout('impBox', 650, 50, 'Imports', 'imp', 'thousand t', 0, 220),
        readout('spentBox', 650, 115, 'Foreign money spent', 'spent', 'm US$', 1, 220),
        readout('savedBox', 650, 180, 'Foreign money saved', 'saved', 'm US$', 1, 220),
        readout('earnBox', 650, 245, 'Earned from exports', 'earned', 'm US$', 1, 220),
        text('n', 650, 350, 240, 'Gains: saves foreign exchange, jobs, uses local raw materials. Risks: home goods may cost more or be of lower quality at first', 11)
      ],
      controls: [slider('made'), slider('need'), slider('wPrice')],
      settings: still
    })
  },

  // ---------------------------------------------------------------- Economic integration
  {
    key: 'integration-stages', subject: 'geography', topic: 'Economic integration', title: 'Steps of economic integration',
    description: 'From a preferential trade area to a political federation: pick a step and see what the members agree to do, with an African example of each.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f8fafc', grid: false, gridSize: 25 },
      variables: [V('stage', 'Step of integration', 1, 1, 6, 1)],
      objects: [
        text('title', 135, 38, 250, 'Steps of economic integration', 14, { bold: true }),
        ...INTEGRATION_STEPS.flatMap((name, i) => {
          const y = 405 - i * 62, n = i + 1, label = `${n}. ${name}`
          return [
            when(box(`sPlain${n}`, 135, y, 240, 48, '#ffffff', '#cbd5e1', label), `stage < ${n}`),
            when(box(`sDone${n}`, 135, y, 240, 48, '#dcfce7', '#15803d', label), `stage > ${n}`),
            when(box(`sNow${n}`, 135, y, 240, 48, '#dbeafe', '#1d4ed8', label), `stage == ${n}`)
          ]
        }),
        text('head', 540, 40, 460, 'What the members agree to do', 14, { bold: true }),
        ...INTEGRATION_FEATURES.flatMap((f, i) => {
          const y = 85 + i * 38, n = i + 1
          return [
            text(`f${n}`, 525, y, 400, f, 12, { align: 'left' }),
            when(text(`yes${n}`, 755, y, 40, '✔', 18, { bold: true, color: '#15803d' }), `stage >= ${n}`),
            when(text(`no${n}`, 755, y, 40, '✘', 18, { bold: true, color: '#94a3b8' }), `stage < ${n}`)
          ]
        }),
        ...INTEGRATION_EXAMPLES.map((ex, i) => when({ ...text(`ex${i + 1}`, 540, 360, 470, ex, 13, { background: '#ffffff' }), h: 78 }, `stage == ${i + 1}`)),
        text('n', 540, 430, 470, 'Each step keeps everything from the steps below it and adds one more thing', 11, { color: '#475569' })
      ],
      controls: [select('stage', 'Step', INTEGRATION_STEPS.map((s, i) => [s, i + 1] as [string, number]))],
      settings: running
    })
  },
  {
    key: 'integration-fta-customs-union', subject: 'geography', topic: 'Economic integration', title: 'Free trade area or customs union: trade deflection',
    description: 'In a free trade area each member keeps its own duty on outside goods, so importers may go round through the member with the lowest duty. A customs union or rules of origin stop this.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f0f9ff', grid: false, gridSize: 25 },
      variables: [
        V('price', 'Price of a TV from outside the bloc', 300, 100, 1000, 10, 'US$'),
        V('tUg', "Uganda's duty on outside goods", 25, 0, 60, 1, '%'), V('tKe', "Kenya's duty on outside goods", 10, 0, 60, 1, '%'),
        V('cu', 'Customs union (one common external tariff)', 0, 0, 1, 1), V('cet', 'Common external tariff', 25, 0, 60, 1, '%'),
        V('roo', 'Rules of origin checked at the border', 0, 0, 1, 1), V('haul', 'Extra transport through Kenya, per TV', 15, 0, 100, 1, 'US$')
      ],
      derived: [
        D('direct', 'Cost straight into Uganda', 'cu ? price*(1 + cet/100) : price*(1 + tUg/100)', 'US$', 0),
        D('viaKe', 'Cost through Kenya', 'cu ? price*(1 + cet/100) + haul : price*(1 + tKe/100) + haul + (roo ? price*tUg/100 : 0)', 'US$', 0),
        D('defl', 'Goods go round through Kenya', 'viaKe < direct ? 1 : 0', '', 0),
        D('lost', 'Duty Uganda loses on each TV', 'viaKe < direct ? price*tUg/100 : 0', 'US$', 0)
      ],
      objects: [
        box('outB', 130, 110, 190, 70, '#e2e8f0', '#475569', 'Outside the bloc'),
        box('keB', 400, 330, 170, 70, '#dcfce7', '#15803d', 'Kenya'),
        box('ugB', 670, 110, 170, 70, '#ccfbf1', '#0f766e', 'Uganda'),
        when(O('arrow', 'straight', 400, 110, 330, 22, { color: '#475569', width: 4, flow: true }), 'not defl'),
        when(O('arrow', 'toKe', 272, 245, 190, 22, { color: '#b45309', width: 4, flow: true }, {}, { rotation: 28 }), 'defl'),
        when(O('arrow', 'keToUg', 528, 245, 190, 22, { color: '#b45309', width: 4, flow: true }, {}, { rotation: -28 }), 'defl'),
        text('pOut', 130, 165, 200, 'TV costs {price} US$', 12, { bold: true }),
        when(text('dUg', 670, 165, 200, 'Uganda duty {tUg}%', 12, { bold: true }), 'not cu'),
        when(text('dKe', 400, 385, 200, 'Kenya duty {tKe}%', 12, { bold: true }), 'not cu'),
        when(text('cUg', 670, 165, 200, 'Common tariff {cet}%', 12, { bold: true }), 'cu'),
        when(text('cKe', 400, 385, 200, 'Common tariff {cet}%', 12, { bold: true }), 'cu'),
        readout('dBox', 130, 290, 'One TV straight into Uganda', 'direct', 'US$', 0, 210),
        readout('vBox', 130, 360, 'One TV brought round through Kenya', 'viaKe', 'US$', 0, 210),
        readout('lBox', 670, 290, 'Duty Uganda loses on each TV', 'lost', 'US$', 0, 210),
        when(text('mDefl', 400, 32, 760, "Trade deflection: importers bring outside goods in through Kenya, the member with the lower duty, and Uganda's government loses its duty", 13, { bold: true, color: '#b45309' }), 'defl'),
        when(text('mCu', 400, 32, 760, 'Customs union: every member charges the same common external tariff, so going round does not pay', 13, { bold: true, color: '#15803d' }), 'not defl and cu'),
        when(text('mRoo', 400, 32, 760, "Rules of origin: goods not made in Kenya pay Uganda's duty at the border, so going round does not pay", 13, { bold: true, color: '#15803d' }), 'not defl and not cu and roo'),
        when(text('mNone', 400, 32, 760, "Goods come straight in: Kenya's lower duty does not cover the extra transport", 13, { bold: true }), 'not defl and not cu and not roo'),
        text('n', 670, 390, 240, 'Free trade area: no duty between members, each keeps its own duty on outsiders. Customs union: one common external tariff', 10, { color: '#475569' })
      ],
      controls: [toggle('cu', 'Customs union'), toggle('roo', 'Rules of origin'), slider('price'), slider('tUg'), slider('tKe'), slider('cet'), slider('haul')],
      settings: running
    })
  },
  {
    key: 'integration-market-size', subject: 'geography', topic: 'Economic integration', title: 'A bigger market: economies of scale',
    description: 'When countries join one market a factory can sell to all of them. Making more spreads its fixed costs, so each item costs less to make.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#fefce8', grid: false, gridSize: 25 },
      variables: [
        V('members', 'Countries in the common market', 1, 1, 8, 1),
        V('buyers', 'Solar lamps bought in each country a year', 20000, 5000, 100000, 5000, 'lamps'),
        V('fixed', 'Fixed costs a year (machines, building, managers)', 400000, 50000, 1000000, 10000, 'US$'),
        V('vc', 'Materials and labour for each lamp', 8, 1, 30, 0.5, 'US$')
      ],
      derived: [
        D('out', 'Lamps made a year', 'members*buyers', 'lamps', 0),
        D('unit', 'Cost of making one lamp', 'fixed/(members*buyers) + vc', 'US$', 2),
        D('unit1', 'Cost when selling in one country only', 'fixed/buyers + vc', 'US$', 2),
        D('save', 'Cheaper than one country by', '(1 - (fixed/(members*buyers) + vc)/(fixed/buyers + vc))*100', '%', 0)
      ],
      objects: [
        text('title', 290, 32, 540, 'Cost of making one lamp as more countries join one market', 14, { bold: true }),
        ...[1, 2, 3, 4, 5, 6, 7, 8].flatMap(i => {
          const x = 70 + (i - 1) * 62, h = `260*(fixed/(${i}*buyers) + vc)/(fixed/buyers + vc)`
          return [
            bar(`b${i}`, x, 375, 44, h, '#cbd5e1'),
            when(bar(`bNow${i}`, x, 375, 44, h, '#2563eb'), `members == ${i}`),
            O('text', `v${i}`, x, 100, 60, 26, { text: `{roundto(fixed/(${i}*buyers) + vc, 1)}`, fontSize: 11, color: '#0f172a', bold: true, align: 'center', background: '', decimals: 1 }, { y: `375 - max(1, ${h}) - 12` }),
            text(`l${i}`, x, 392, 40, `${i}`, 12, { bold: true })
          ]
        }),
        text('axis', 287, 420, 500, 'Number of member countries (cost of one lamp in US$ above each bar)', 11, { color: '#475569' }),
        readout('outBox', 690, 80, 'Lamps made a year', 'out', 'lamps', 0, 190),
        readout('unitBox', 690, 145, 'Cost of one lamp now', 'unit', 'US$', 2, 190),
        readout('oneBox', 690, 210, 'With one country only', 'unit1', 'US$', 2, 190),
        readout('saveBox', 690, 275, 'Cheaper by', 'save', '%', 0, 190),
        text('n', 690, 375, 200, 'Fixed costs are shared over more lamps: economies of scale. Cheaper goods sell better at home and can compete abroad', 11)
      ],
      controls: [slider('members'), slider('buyers'), slider('fixed'), slider('vc')],
      settings: still
    })
  },
  {
    key: 'integration-unequal-gains', subject: 'geography', topic: 'Economic integration', title: 'Unequal gains: where new factories go',
    description: 'New factories in a bloc go mostly to the member with the best roads, power and skilled workers. Watch the gap grow over 20 years, and what a transfer tax does.',
    build: () => doc({
      variables: [
        V('sKe', 'Kenya: roads, power, skilled workers (score)', 80, 10, 100, 1), V('sUg', 'Uganda: roads, power, skilled workers (score)', 55, 10, 100, 1),
        V('sTz', 'Tanzania: roads, power, skilled workers (score)', 50, 10, 100, 1), V('firms', 'New factories a year in the whole bloc', 30, 0, 100, 1),
        V('tax', 'Transfer tax on Kenyan factory goods', 0, 0, 50, 1, '%')
      ],
      derived: [
        D('aKe', 'Pull of Kenya', 'sKe^2', '', 0), D('aUg', 'Pull of Uganda', '(sUg*(1 + tax/100))^2', '', 0), D('aTz', 'Pull of Tanzania', '(sTz*(1 + tax/100))^2', '', 0),
        D('fKe', 'New factories a year: Kenya', 'firms*aKe/(aKe + aUg + aTz)', '', 1),
        D('fUg', 'New factories a year: Uganda', 'firms*aUg/(aKe + aUg + aTz)', '', 1),
        D('fTz', 'New factories a year: Tanzania', 'firms*aTz/(aKe + aUg + aTz)', '', 1),
        D('shareKe', "Kenya's share of new factories", '100*aKe/(aKe + aUg + aTz)', '%', 0)
      ],
      objects: [
        graph('built', 320, 230, 600, 400, 'Factories built since the bloc began', { y1: 'fKe*t', n1: 'Kenya', c1: '#15803d', y2: 'fUg*t', n2: 'Uganda', c2: '#0f766e', y3: 'fTz*t', n3: 'Tanzania', c3: '#2563eb', xLabel: 'Years', yLabel: 'Factories' }),
        readout('keBox', 710, 50, 'Kenya: new a year', 'fKe', '', 1, 170),
        readout('ugBox', 710, 115, 'Uganda: new a year', 'fUg', '', 1, 170),
        readout('tzBox', 710, 180, 'Tanzania: new a year', 'fTz', '', 1, 170),
        readout('shBox', 710, 245, "Kenya's share", 'shareKe', '%', 0, 170),
        when(text('pol', 710, 345, 170, 'Polarisation: most new factories go where services are best. Poorer members feel they lose (one cause of the first EAC breaking up in 1977)', 10, { bold: true, color: '#b91c1c' }), 'shareKe > 50'),
        when(text('fair', 710, 345, 170, 'New factories are spread more evenly between the members', 10, { bold: true, color: '#15803d' }), 'shareKe <= 50'),
        when(text('tt', 710, 420, 170, 'Transfer tax (1967 EAC Treaty): lets poorer members protect their own factories', 10, { color: '#475569' }), 'tax > 0')
      ],
      controls: [slider('sKe'), slider('sUg'), slider('sTz'), slider('firms'), slider('tax'), button('reset', 'Start again')],
      settings: { autoplay: true, speed: 2, showTime: true, showToolbar: true },
      rules: [rule('t >= 20', 'pause')]
    })
  },
  {
    key: 'integration-single-currency', subject: 'geography', topic: 'Economic integration', title: 'Monetary union: one currency',
    description: 'With separate currencies traders lose money changing shillings and face exchange-rate swings. One currency removes both, but members give up their own money policy.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f0fdf4', grid: false, gridSize: 25 },
      variables: [
        V('trade', 'Trade between the members a year', 3000, 500, 10000, 100, 'm US$'),
        V('fee', 'Cost of changing money (bank fees, buy/sell rates)', 3, 0, 10, 0.5, '%'),
        V('swing', 'How much the exchange rate moves in a year', 8, 0, 30, 1, '%'),
        V('union', 'One currency for all members', 0, 0, 1, 1)
      ],
      derived: [
        D('cost', 'Lost to changing money each year', 'union ? 0 : trade*fee/100', 'm US$', 0),
        D('risk', 'Trade value a rate swing can change', 'union ? 0 : trade*swing/100', 'm US$', 0),
        D('saved', 'Saved each year with one currency', 'trade*fee/100', 'm US$', 0)
      ],
      objects: [
        box('ugB', 150, 150, 160, 80, '#ccfbf1', '#0f766e', 'Uganda'),
        box('keB', 650, 150, 160, 80, '#dcfce7', '#15803d', 'Kenya'),
        when(box('bank', 400, 150, 150, 80, '#fef3c7', '#b45309', 'Money changer'), 'not union'),
        when(O('arrow', 'a1', 277, 150, 90, 22, { color: '#0f766e', width: 4, flow: true }), 'not union'),
        when(O('arrow', 'a2', 522, 150, 90, 22, { color: '#15803d', width: 4, flow: true }), 'not union'),
        when(O('arrow', 'a3', 400, 150, 330, 22, { color: '#2563eb', width: 4, flow: true }), 'union'),
        when(text('feeT', 400, 210, 200, 'Takes {fee}% each time', 12, { bold: true, color: '#b45309' }), 'not union'),
        when(text('uT', 400, 120, 300, 'One currency: pay straight across', 12, { bold: true, color: '#2563eb' }), 'union'),
        when(text('cUg', 150, 210, 200, 'Uganda shillings', 12), 'not union'),
        when(text('cKe', 650, 210, 200, 'Kenya shillings', 12), 'not union'),
        when(text('cUg2', 150, 210, 200, 'Shared currency', 12, { color: '#2563eb' }), 'union'),
        when(text('cKe2', 650, 210, 200, 'Shared currency', 12, { color: '#2563eb' }), 'union'),
        readout('costBox', 150, 290, 'Lost to changing money a year', 'cost', 'm US$', 0, 210),
        readout('riskBox', 400, 290, 'Trade value a rate swing can change', 'risk', 'm US$', 0, 220),
        readout('saveBox', 650, 290, 'Saved with one currency', 'saved', 'm US$', 0, 210),
        when(text('mNo', 400, 40, 760, 'Separate currencies: traders must change money, paying fees and facing exchange-rate changes', 14, { bold: true }), 'not union'),
        when(text('mYes', 400, 40, 760, 'Monetary union: one currency and one central bank, so nothing is lost changing money', 14, { bold: true, color: '#15803d' }), 'union'),
        ({ ...text('n', 400, 390, 740, 'Gains: no changing fees, no exchange-rate risk, prices easy to compare, more trade.\nLosses: a member cannot set its own interest rate or change its exchange rate to help its exports; all must keep to rules on debt and inflation.\nThe EAC signed a protocol in 2013 to work towards one currency.', 11, { background: '#ffffff' }), h: 62 })
      ],
      controls: [toggle('union', 'One currency'), slider('trade'), slider('fee'), slider('swing')],
      settings: running
    })
  }
]
