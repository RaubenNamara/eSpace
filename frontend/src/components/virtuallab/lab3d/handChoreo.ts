import * as THREE from 'three'
import { RoundedBoxGeometry } from 'three/examples/jsm/geometries/RoundedBoxGeometry.js'

/** Skin tone of the hand (warm medium brown). */
export const HAND_SKIN = 0x9a6440

/**
 * A real-looking bare hand with a white lab-coat sleeve, for showing apparatus being picked up,
 * carried and poured, and the burette tap being worked. Origin at the centre of the palm; the palm
 * faces -z (into whatever it holds, seen from the front), the fingers run off to the left (-x) and
 * curl round behind (-z), the thumb is on top (+y) and the arm runs off to the front right towards
 * the person standing at the bench. Each finger has three tapered joints and a nail.
 */
export function buildGlovedHand(): THREE.Group {
  const g = new THREE.Group()
  const skin = new THREE.MeshPhysicalMaterial({
    color: HAND_SKIN, roughness: 0.58, metalness: 0,
    sheen: 0.5, sheenColor: new THREE.Color(0xffc8a8), sheenRoughness: 0.55,
    clearcoat: 0.12, clearcoatRoughness: 0.6,
  })
  const palmSkin = skin.clone()
  palmSkin.color = new THREE.Color(HAND_SKIN).lerp(new THREE.Color(0xe7b49a), 0.35) // palms are lighter
  const nailMat = new THREE.MeshPhysicalMaterial({ color: 0xe9c7b6, roughness: 0.22, clearcoat: 0.9, clearcoatRoughness: 0.15 })
  const sleeveMat = new THREE.MeshStandardMaterial({ color: 0xf8fafc, roughness: 0.85 })
  const capsule = (r: number, len: number) => new THREE.CapsuleGeometry(r, len, 6, 14)

  // Palm: a soft, slightly domed block with a lighter inner face and fleshy pads
  const back = new THREE.Mesh(new RoundedBoxGeometry(0.031, 0.035, 0.0105, 5, 0.0048), skin)
  back.position.z = 0.0004
  const inner = new THREE.Mesh(new THREE.SphereGeometry(1, 24, 16), palmSkin)
  inner.scale.set(0.0152, 0.0172, 0.0046)
  inner.position.z = -0.0035
  // The ball of the thumb (thenar) and the heel of the hand
  const thenar = new THREE.Mesh(new THREE.SphereGeometry(1, 20, 14), palmSkin)
  thenar.scale.set(0.0105, 0.0085, 0.0058)
  thenar.position.set(0.006, 0.008, -0.0035)
  const heel = new THREE.Mesh(new THREE.SphereGeometry(1, 20, 14), palmSkin)
  heel.scale.set(0.009, 0.013, 0.0055)
  heel.position.set(0.009, -0.006, -0.003)
  g.add(back, inner, thenar, heel)

  /** A finger (or thumb) as a chain of joints; each segment runs along -x and bends towards -z. */
  function finger(lens: number[], r: number, bends: number[], nailW: number): THREE.Group {
    const root = new THREE.Group()
    let parent: THREE.Object3D = root
    lens.forEach((len, i) => {
      const joint = new THREE.Group()
      joint.rotation.y = -bends[i]
      if (i > 0) joint.position.x = -lens[i - 1]
      parent.add(joint)
      const rr = r * (1 - i * 0.09)
      const seg = new THREE.Mesh(capsule(rr, Math.max(0.0005, len - rr * 0.6)), skin)
      seg.rotation.z = Math.PI / 2
      seg.position.x = -len / 2
      seg.scale.set(1, 1, 0.9) // a little flatter front to back, as fingers are
      joint.add(seg)
      if (i === lens.length - 1) {
        // The nail on the back of the last joint, and the pad of the fingertip
        const nail = new THREE.Mesh(new THREE.SphereGeometry(1, 16, 10), nailMat)
        nail.scale.set(len * 0.42, nailW, rr * 0.32)
        nail.position.set(-len * 0.62, 0, rr * 0.72)
        joint.add(nail)
      } else {
        // A knuckle on the back of each joint
        const knuckle = new THREE.Mesh(new THREE.SphereGeometry(1, 12, 8), skin)
        knuckle.scale.set(rr * 0.85, rr * 0.95, rr * 0.6)
        knuckle.position.set(-len, 0, rr * 0.45)
        joint.add(knuckle)
      }
      parent = joint
    })
    return root
  }

  // Index to little finger, top (+y, by the thumb) to bottom: lengths of the three joints, girth, curl
  const FINGERS = [
    { y: 0.0122, x: -0.0152, lens: [0.0105, 0.0068, 0.0058], r: 0.0040 },
    { y: 0.0041, x: -0.0158, lens: [0.0116, 0.0076, 0.0062], r: 0.0042 },
    { y: -0.0041, x: -0.0154, lens: [0.0110, 0.0071, 0.0060], r: 0.0039 },
    { y: -0.0118, x: -0.0138, lens: [0.0086, 0.0056, 0.0052], r: 0.0034 },
  ]
  FINGERS.forEach((f, i) => {
    const fg = finger(f.lens, f.r, [0.45 + i * 0.05, 0.85, 0.55], f.r * 0.62)
    fg.position.set(f.x, f.y, -0.0005)
    fg.rotation.z = (i - 1.5) * -0.04 // fingers fan out very slightly
    g.add(fg)
  })
  // Thumb: from the ball of the thumb, out over the top and bending in towards the fingers
  const thumbBase = new THREE.Group()
  thumbBase.position.set(0.004, 0.0135, -0.004)
  thumbBase.rotation.z = -0.7
  const thumb = finger([0.0125, 0.0092, 0.0075], 0.0052, [0.6, 0.5, 0.45], 0.0033)
  thumbBase.add(thumb)
  g.add(thumbBase)

  // Wrist (skin) and lab-coat sleeve, running off towards the front right
  const dir = new THREE.Vector3(1, -0.5, 0.45).normalize()
  const up = new THREE.Vector3(0, 1, 0)
  const base = new THREE.Vector3(0.012, -0.012, 0.004)
  const wrist = new THREE.Mesh(new THREE.CylinderGeometry(0.0108, 0.0124, 0.036, 20), skin)
  wrist.quaternion.setFromUnitVectors(up, dir)
  wrist.position.copy(base.clone().addScaledVector(dir, 0.016))
  wrist.scale.set(1, 1, 0.8)
  const sleeve = new THREE.Mesh(new THREE.CylinderGeometry(0.017, 0.019, 0.075, 20), sleeveMat)
  sleeve.quaternion.setFromUnitVectors(up, dir)
  sleeve.position.copy(base.clone().addScaledVector(dir, 0.034 + 0.0375))
  const cuff = new THREE.Mesh(new THREE.TorusGeometry(0.0165, 0.0025, 10, 24), sleeveMat)
  cuff.quaternion.setFromUnitVectors(new THREE.Vector3(0, 0, 1), dir)
  cuff.position.copy(base.clone().addScaledVector(dir, 0.035))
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
