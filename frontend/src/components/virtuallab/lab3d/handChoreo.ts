import * as THREE from 'three'
import { RoundedBoxGeometry } from 'three/examples/jsm/geometries/RoundedBoxGeometry.js'

/**
 * A gloved hand (blue nitrile lab glove) with a white lab-coat sleeve, for showing apparatus being
 * picked up, carried and poured. Origin at the centre of the palm; the palm faces -z (into whatever
 * it holds, seen from the front), the fingers wrap round to the left and behind, the arm runs off to
 * the front right towards the person standing at the bench.
 */
export function buildGlovedHand(): THREE.Group {
  const g = new THREE.Group()
  const glove = new THREE.MeshStandardMaterial({ color: 0x60a5fa, roughness: 0.55 })
  const sleeveMat = new THREE.MeshStandardMaterial({ color: 0xf8fafc, roughness: 0.8 })

  const palm = new THREE.Mesh(new RoundedBoxGeometry(0.03, 0.034, 0.012, 3, 0.005), glove)
  g.add(palm)
  // Four fingers, each a knuckle segment along the front and a tip curling round behind
  for (let i = 0; i < 4; i++) {
    const y = 0.0125 - i * 0.0083
    const len = i === 0 || i === 3 ? 0.013 : 0.016
    const base = new THREE.Mesh(new THREE.CapsuleGeometry(0.0039, len, 4, 10), glove)
    base.rotation.z = Math.PI / 2
    base.position.set(-0.015 - len / 2, y, -0.002)
    const tip = new THREE.Mesh(new THREE.CapsuleGeometry(0.0036, 0.012, 4, 10), glove)
    tip.rotation.x = Math.PI / 2
    tip.rotation.y = 0.5
    tip.position.set(-0.018 - len, y, -0.011)
    g.add(base, tip)
  }
  const thumb = new THREE.Mesh(new THREE.CapsuleGeometry(0.0045, 0.018, 4, 10), glove)
  thumb.rotation.z = -0.6
  thumb.position.set(-0.004, 0.024, -0.006)
  g.add(thumb)

  // Wrist and sleeve, running off towards the front right
  const dir = new THREE.Vector3(1, -0.5, 0.45).normalize()
  const up = new THREE.Vector3(0, 1, 0)
  const wrist = new THREE.Mesh(new THREE.CylinderGeometry(0.0105, 0.012, 0.035, 14), glove)
  wrist.quaternion.setFromUnitVectors(up, dir)
  wrist.position.copy(new THREE.Vector3(0.012, -0.012, 0.004).addScaledVector(dir, 0.017))
  const sleeve = new THREE.Mesh(new THREE.CylinderGeometry(0.017, 0.019, 0.075, 16), sleeveMat)
  sleeve.quaternion.setFromUnitVectors(up, dir)
  sleeve.position.copy(new THREE.Vector3(0.012, -0.012, 0.004).addScaledVector(dir, 0.034 + 0.0375))
  const cuff = new THREE.Mesh(new THREE.TorusGeometry(0.0165, 0.0025, 8, 20), sleeveMat)
  cuff.quaternion.setFromUnitVectors(new THREE.Vector3(0, 0, 1), dir)
  cuff.position.copy(new THREE.Vector3(0.012, -0.012, 0.004).addScaledVector(dir, 0.035))
  g.add(wrist, sleeve, cuff)

  g.traverse(o => { if (o instanceof THREE.Mesh) { o.castShadow = true; o.raycast = () => {} } })
  g.visible = false
  return g
}

/** One timed piece of a choreography: start runs once, tick every frame with eased progress 0..1. */
export type Seg = { dur: number; start?: () => void; tick?: (u: number) => void; end?: () => void }

const ease = (u: number) => u * u * (3 - 2 * u)

/** Plays queued segments one after another, in step with the render loop. */
export class Choreo {
  private queue: Seg[] = []
  private t = 0
  private started = false

  get busy() { return this.queue.length > 0 }

  add(...segs: Seg[]) { this.queue.push(...segs) }

  update(dt: number) {
    let left = Math.min(dt, 0.25) // a slow frame never skips a whole movement
    while (this.queue.length) {
      const s = this.queue[0]
      if (!this.started) { this.started = true; this.t = 0; s.start?.() }
      this.t += left
      const u = s.dur > 0 ? Math.min(1, this.t / s.dur) : 1
      s.tick?.(ease(u))
      if (u < 1) return
      s.end?.()
      left = Math.max(0, this.t - s.dur)
      this.queue.shift()
      this.started = false
      if (left <= 0) return
    }
  }
}

/** Where an object's origin must be (rotated by rot about z) for its local point to sit at world. */
export function originFor(local: THREE.Vector3, world: THREE.Vector3, rot: number): THREE.Vector3 {
  const c = Math.cos(rot), s = Math.sin(rot)
  return new THREE.Vector3(world.x - (local.x * c - local.y * s), world.y - (local.x * s + local.y * c), world.z - local.z)
}
