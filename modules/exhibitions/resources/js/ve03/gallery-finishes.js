import * as THREE from 'three';
import { RoomEnvironment } from 'three/addons/environments/RoomEnvironment.js';
import { displayBasis } from './gallery-display-layout.js';
import { installGalleryDaylight } from './gallery-daylight.js';

const ROOM_PALETTES = [
    { wall: 0xf4ebdd, ceiling: 0xfff9ec, marble: 0xfffaf4, scale: 3.1, lamp: 0xffedcf },
    { wall: 0xe7d5bd, ceiling: 0xfff2da, marble: 0xfff3e7, scale: 2.25, lamp: 0xffe1b9 },
    { wall: 0xf0eee9, ceiling: 0xf8f8f5, marble: 0xf1f4fa, scale: 2.75, lamp: 0xfff2e5 },
    { wall: 0xf4e5d1, ceiling: 0xfff8e8, marble: 0xfff5ec, scale: 3.6, lamp: 0xffe5c2 },
];

function finishRooms(rooms) {
    return rooms.filter(({ bounds }) => bounds?.min?.length === 3 && bounds?.max?.length === 3
        && [...bounds.min, ...bounds.max].every(Number.isFinite)).map(({ code, bounds }, index) => ({
        code,
        box: new THREE.Box3(new THREE.Vector3(...bounds.min), new THREE.Vector3(...bounds.max)),
        style: ROOM_PALETTES[index % ROOM_PALETTES.length],
        index,
    }));
}

function roomAt(rooms, position) {
    return rooms.find(({ box }) => box.clone().expandByScalar(0.36).containsPoint(position));
}

function materialRole(name) {
    if (/reflecting.water|reflecting.pool/i.test(name)) return 'water';
    if (/landscape|sky|window|glass|water|garden|hedge|plant|artwork|image|picture|emissive|lightwarm|architectural.light|carpet|runner/i.test(name)) return 'preserve';
    if (/crystal|diamond/i.test(name)) return 'crystal';
    if (/silver|chrome|steel/i.test(name)) return 'silver';
    if (/gold|brass|bronze|gild|arch.trim|ornament/i.test(name)) return 'gold';
    if (/velvet|leather|upholster|bench|chair|seat/i.test(name)) return 'upholstery';
    if (/marble|travertine|limestone|terrazzo|floor|ground|column|pillar|stone|carpet.floor/i.test(name)) return 'stone';
    if (/plaster|ceiling|wall|stucco|drywall|arch|soffit|coving/i.test(name)) return 'plaster';
    return null;
}

function anonymousArchitecture(mesh, material, rooms) {
    if (mesh.isInstancedMesh || material.transparent || material.alphaTest > 0) return null;
    const generic = /^(?:|(?:node|object|mesh|group|geometry|scene|material|mat|default|lambert|standard|cube|cylinder|box|primitive)(?:[_. -].*|\d*)?)$/i;
    if (!generic.test(mesh.name) || !generic.test(material.name)) return null;
    const box = new THREE.Box3().setFromObject(mesh);
    const size = box.getSize(new THREE.Vector3());
    if (!rooms.some((room) => room.box.intersectsBox(box))) return null;
    if (size.y < 0.35 && size.x > 1.6 && size.z > 1.6) {
        return rooms.some((room) => Math.abs(box.min.y - room.box.min.y) < 0.27) ? 'stone' : 'plaster';
    }
    if (size.y >= 2.1 && Math.min(size.x, size.z) < 0.45 && Math.max(size.x, size.z) > 1.65) return 'plaster';
    if (!material.map && size.y >= 2.6 && size.x > 3.4 && size.z > 3.4) return 'architecture';
    return null;
}

function installArchitectureShader(material, role, rooms, marble) {
    const sections = rooms.slice(0, 18);
    material.onBeforeCompile = (shader) => {
        shader.uniforms.galleryMarble = { value: marble };
        shader.uniforms.galleryLow = { value: sections.map(({ box }) => box.min) };
        shader.uniforms.galleryHigh = { value: sections.map(({ box }) => box.max) };
        shader.uniforms.galleryWall = { value: sections.map(({ style }) => new THREE.Color(style.wall)) };
        shader.uniforms.galleryCeiling = { value: sections.map(({ style }) => new THREE.Color(style.ceiling)) };
        shader.uniforms.galleryStone = { value: sections.map(({ style }) => new THREE.Color(style.marble)) };
        shader.uniforms.gallerySlab = { value: sections.map(({ style }) => style.scale) };

        shader.vertexShader = `varying vec3 galleryPosition; varying vec3 galleryNormal;\n${shader.vertexShader}`
            .replace('#include <project_vertex>', `
                galleryPosition = (modelMatrix * vec4(transformed, 1.0)).xyz;
                galleryNormal = normalize(mat3(modelMatrix) * objectNormal);
                #include <project_vertex>
            `);
        shader.fragmentShader = `
            varying vec3 galleryPosition;
            varying vec3 galleryNormal;
            ${marble ? 'uniform sampler2D galleryMarble;' : ''}
            ${sections.length ? `
                uniform vec3 galleryLow[${sections.length}];
                uniform vec3 galleryHigh[${sections.length}];
                uniform vec3 galleryWall[${sections.length}];
                uniform vec3 galleryCeiling[${sections.length}];
                uniform vec3 galleryStone[${sections.length}];
                uniform float gallerySlab[${sections.length}];
            ` : ''}
            ${shader.fragmentShader}
        `.replace('#include <map_fragment>', `
            #include <map_fragment>
            vec3 galleryW = vec3(0.89, 0.82, 0.72);
            vec3 galleryC = vec3(1.0, 0.96, 0.89);
            vec3 galleryS = vec3(1.0, 0.96, 0.92);
            float slab = 3.0;
            float galleryFloor = 0.0;
            ${sections.length ? `
                for (int i = 0; i < ${sections.length}; ++i) {
                    vec3 p = galleryPosition;
                    if (all(greaterThanEqual(p, galleryLow[i] - vec3(0.22))) && all(lessThanEqual(p, galleryHigh[i] + vec3(0.22)))) {
                        galleryW = galleryWall[i];
                        galleryC = galleryCeiling[i];
                        galleryS = galleryStone[i];
                        slab = gallerySlab[i];
                        galleryFloor = galleryLow[i].y;
                        break;
                    }
                }
            ` : ''}
            vec3 gn = abs(normalize(galleryNormal));
            ${(role === 'stone' || role === 'architecture') && marble ? `
                vec3 axisWeight = pow(gn, vec3(10.0));
                axisWeight /= max(0.001, axisWeight.x + axisWeight.y + axisWeight.z);
                vec3 p = galleryPosition / slab;
                vec3 polished = texture2D(galleryMarble, p.zy).rgb * axisWeight.x
                    + texture2D(galleryMarble, p.xz).rgb * axisWeight.y
                    + texture2D(galleryMarble, vec2(p.x + 0.39, p.y)).rgb * axisWeight.z;
                vec2 tile = abs(fract(galleryPosition.xz / (slab * 0.63) + 0.5) - 0.5);
                float joint = 1.0 - smoothstep(0.001, 0.006, min(tile.x, tile.y));
                vec3 stoneFinish = mix(polished * galleryS, vec3(0.43, 0.39, 0.35), joint * gn.y * 0.36);
                ${role === 'architecture'
                    ? 'diffuseColor.rgb *= galleryPosition.y < galleryFloor + 0.25 ? mix(galleryW, stoneFinish, gn.y) : mix(galleryW, galleryC, gn.y);'
                    : 'diffuseColor.rgb *= stoneFinish;'}
            ` : role === 'plaster' ? `
                float fine = fract(sin(dot(floor(galleryPosition * 120.0), vec3(12.9898, 78.233, 43.21))) * 43758.5453);
                diffuseColor.rgb *= mix(galleryW, galleryC, smoothstep(0.6, 0.98, gn.y)) * (0.985 + 0.025 * fine);
            ` : 'diffuseColor.rgb *= galleryS;'}
        `);
    };
    material.customProgramCacheKey = () => `exhibition-finish-${role}-${sections.length}-${Boolean(marble)}`;
    material.needsUpdate = true;
}

function setFinish(material, role, texture, rooms, replaced) {
    if (!material?.isMeshStandardMaterial || !role) return;
    if (role === 'water') {
        material.color.set(0x4b7d84);
        material.roughness = 0.15;
        material.metalness = 0.32;
        material.opacity = 0.86;
        material.envMapIntensity = 1.3;
        return;
    }
    if (role === 'foliage' || role === 'wood') {
        material.color.set(role === 'foliage' ? 0x657849 : 0x695747);
        material.metalness = 0;
        material.roughness = 0.92;
        return;
    }
    if (role === 'stone' || role === 'plaster' || role === 'architecture') {
        if (material.map && (role === 'plaster' || texture)) {
            replaced.add(material.map);
            material.map = null;
        }
        material.color.set(0xffffff);
        material.side = THREE.DoubleSide;
        material.roughness = role === 'stone' ? 0.29 : 0.79;
        material.metalness = role === 'stone' ? 0.035 : 0;
        material.envMapIntensity = role === 'stone' ? 0.48 : 0.29;
        installArchitectureShader(material, role, rooms, texture);
    } else if (role === 'upholstery') {
        material.color.set(0x51222d);
        material.roughness = 0.86;
        material.metalness = 0;
    } else {
        material.color.set({ gold: 0xe0af5f, silver: 0xd7dce2, crystal: 0xe7f3ff }[role]);
        material.metalness = role === 'crystal' ? 0.42 : 0.83;
        material.roughness = role === 'crystal' ? 0.10 : 0.27;
        material.envMapIntensity = role === 'crystal' ? 1.5 : 1.1;
    }
}

function coverAuroraApseFloors(group, environment, collisionMeshes, rooms, marble, replaced) {
    // These two marble floors exist in the collision GLB but are missing
    // their upwards-facing render surfaces in the bundled Aurora model.
    if (!environment.getObjectByName('NODE_MARBLE') || !environment.getObjectByName('SKYLIGHT_DAY_1')) return [];
    const apses = rooms.filter(({ code }) => code === 'north-apse' || code === 'south-apse');
    if (!apses.length) return [];
    const vertices = [];
    const triangle = [new THREE.Vector3(), new THREE.Vector3(), new THREE.Vector3()];
    const first = new THREE.Vector3();
    const second = new THREE.Vector3();
    for (const mesh of collisionMeshes) {
        const position = mesh.geometry?.getAttribute('position');
        if (!position) continue;
        const index = mesh.geometry.index;
        for (let offset = 0; offset + 2 < (index?.count ?? position.count); offset += 3) {
            triangle.forEach((point, i) => point.fromBufferAttribute(position, index ? index.getX(offset + i) : offset + i)
                .applyMatrix4(mesh.matrixWorld));
            const [a, b, c] = triangle;
            if (first.subVectors(b, a).cross(second.subVectors(c, a)).y < 0.001) continue;
            if (!apses.some(({ box }) => triangle.every((point) => Math.abs(point.y - box.min.y) < 0.02
                && point.x >= box.min.x - 0.03 && point.x <= box.max.x + 0.03
                && point.z >= box.min.z - 0.03 && point.z <= box.max.z + 0.03))) continue;
            triangle.forEach((point) => vertices.push(point.x, point.y + 0.008, point.z));
        }
    }
    if (!vertices.length) return [];
    const geometry = new THREE.BufferGeometry();
    geometry.setAttribute('position', new THREE.Float32BufferAttribute(vertices, 3));
    geometry.computeVertexNormals();
    const material = new THREE.MeshStandardMaterial();
    setFinish(material, 'stone', marble, rooms, replaced);
    const surface = new THREE.Mesh(geometry, material);
    surface.name = 'VE03_APSE_MARBLE_FLOORS';
    group.add(surface);
    const plaster = new THREE.MeshStandardMaterial();
    setFinish(plaster, 'plaster', marble, rooms, replaced);
    for (const { code, box } of apses) {
        const north = code === 'north-apse';
        const geometry = new THREE.SphereGeometry(1, 48, 18, north ? 0 : Math.PI, Math.PI, 0, Math.PI / 2);
        const dome = new THREE.Mesh(geometry, plaster);
        const springLine = box.max.y - 1.42;
        dome.position.set((box.min.x + box.max.x) / 2, springLine, north ? box.min.z : box.max.z);
        dome.scale.set((box.max.x - box.min.x) / 2 + 0.025, 1.45, box.max.z - box.min.z + 0.025);
        dome.name = 'VE03_APSE_DOME_LINING_' + code;
        group.add(dome);
    }
    return [material, plaster];
}

function bulbMaterial() {
    return new THREE.MeshStandardMaterial({ color: 0xfff4dc, emissive: 0xffe1ae, emissiveIntensity: 1.4, roughness: 0.38 });
}

function displayLight(rooms, basis) {
    const { center, forward, height } = basis;
    const room = roomAt(rooms, center);
    const source = center.clone().addScaledVector(forward, 0.60);
    source.y = Math.min(center.y + height / 2 + 0.57, (room?.box.max.y ?? Infinity) - 0.24);
    if (source.y <= center.y + height / 2 + 0.12) return null;
    return { source, target: center, color: room?.style.lamp ?? 0xffead0 };
}

function installFixtures(group, spots, geometry, housing, bulb) {
    if (!spots.length) return;
    const barrels = new THREE.InstancedMesh(geometry.barrel, housing, spots.length);
    const lenses = new THREE.InstancedMesh(geometry.lens, bulb, spots.length);
    const fixture = new THREE.Object3D();
    const localBarrel = new THREE.Matrix4().makeRotationX(Math.PI / 2);
    const localLens = new THREE.Matrix4().makeTranslation(0, 0, 0.096);
    spots.forEach(({ source, target }, index) => {
        fixture.position.copy(source);
        fixture.lookAt(target);
        fixture.updateMatrix();
        barrels.setMatrixAt(index, fixture.matrix.clone().multiply(localBarrel));
        lenses.setMatrixAt(index, fixture.matrix.clone().multiply(localLens));
    });
    group.add(barrels, lenses);
}

function stageChandelier(group, room, gold, silver, crystal, bulb) {
    const center = room.box.getCenter(new THREE.Vector3());
    const size = room.box.getSize(new THREE.Vector3());
    if (size.y < 3.3 || Math.min(size.x, size.z) < 2.7) return;
    const ringSize = Math.min(0.73, Math.min(size.x, size.z) * 0.13);
    const chandelier = new THREE.Group();
    chandelier.position.set(center.x, room.box.max.y - 0.80, center.z);
    const rings = room.index % 2 ? [1, 0.58] : [1, 0.74, 0.45];
    for (const [index, scale] of rings.entries()) {
        const polishedMetal = (index + room.index) % 2 ? silver : gold;
        const ring = new THREE.Mesh(new THREE.TorusGeometry(ringSize * scale, 0.024, 8, 40), polishedMetal);
        ring.rotation.x = Math.PI / 2;
        ring.position.y = -index * 0.16;
        chandelier.add(ring);
    }
    const pendant = new THREE.OctahedronGeometry(0.075);
    const ornament = new THREE.InstancedMesh(pendant, crystal, 24);
    const matrix = new THREE.Object3D();
    for (let index = 0; index < 24; index++) {
        const angle = index * Math.PI / 12;
        const inner = index % 2;
        const radius = ringSize * (inner ? 0.74 : 1);
        matrix.position.set(Math.cos(angle) * radius, inner ? -0.30 : -0.16, Math.sin(angle) * radius);
        matrix.rotation.y = angle;
        matrix.scale.set(0.74, inner ? 2.4 : 1.9, 0.74);
        matrix.updateMatrix();
        ornament.setMatrixAt(index, matrix.matrix);
    }
    const stem = new THREE.Mesh(new THREE.CylinderGeometry(0.022, 0.04, 0.58, 10), gold);
    stem.position.y = 0.28;
    const core = new THREE.Mesh(new THREE.SphereGeometry(0.092, 12, 8), bulb);
    core.position.y = -0.17;
    chandelier.add(ornament, stem, core);
    group.add(chandelier);
}

export class GalleryFinishes {
    constructor(renderer, scene, environment, manifest, marble, collisionMeshes) {
        this.scene = scene;
        this.marble = marble;
        this.replaced = new Set();
        const rooms = finishRooms(manifest.rooms || []);
        const rig = new RoomEnvironment();
        const pmrem = new THREE.PMREMGenerator(renderer);
        this.reflections = pmrem.fromScene(rig, 0.06);
        rig.dispose();
        pmrem.dispose();
        scene.environment = this.reflections.texture;
        scene.environmentIntensity = 0.68;
        const materials = new Map();
        const derived = new Map();
        const furnishedRooms = new Set();
        environment.traverse((object) => {
            if (/chandelier|lustre|candelabr/i.test(object.name)) {
                const room = roomAt(rooms, object.getWorldPosition(new THREE.Vector3()));
                if (room) furnishedRooms.add(room);
            }
            if (object.isLight && /window|skylight/i.test(object.name)) object.intensity *= 1.13;
            if (!object.isMesh || object.isSkinnedMesh) return;
            const finish = (material) => {
                if (!material?.isMeshStandardMaterial) return material;
                const planting = /tree.trunk|olive.trunk/i.test(object.name) ? 'wood'
                    : /sculptural.olive|tree.canopy|tree.foliage/i.test(object.name) ? 'foliage' : null;
                const authored = planting ? null : materialRole(material.name);
                if (authored === 'preserve') return material;
                if (authored) {
                    materials.set(material, authored);
                    return material;
                }
                const role = planting || materialRole(object.name) || anonymousArchitecture(object, material, rooms);
                if (!role || role === 'preserve') return material;
                if (!derived.has(material)) derived.set(material, new Map());
                const roles = derived.get(material);
                if (!roles.has(role)) {
                    const dedicated = material.clone();
                    roles.set(role, dedicated);
                    materials.set(dedicated, role);
                }
                return roles.get(role);
            };
            object.material = Array.isArray(object.material) ? object.material.map(finish) : finish(object.material);
        });
        for (const [material, role] of materials) setFinish(material, role, marble, rooms, this.replaced);

        this.group = new THREE.Group();
        this.group.name = 'VE03_GALLERY_LIGHTING';
        const daylightMaterials = installGalleryDaylight(this.group, environment, rooms);
        const apseMaterials = coverAuroraApseFloors(this.group, environment, collisionMeshes, rooms, marble, this.replaced);
        const gold = new THREE.MeshStandardMaterial({ color: 0xd7ac67, metalness: 0.86, roughness: 0.29 });
        const silver = new THREE.MeshStandardMaterial({ color: 0xd4d9de, metalness: 0.82, roughness: 0.24 });
        const crystal = new THREE.MeshStandardMaterial({ color: 0xe3faff, metalness: 0.48, roughness: 0.09, envMapIntensity: 1.6 });
        const bulb = bulbMaterial();
        rooms.filter((room) => !furnishedRooms.has(room)).forEach((room) => {
            stageChandelier(this.group, room, gold, silver, crystal, bulb);
        });
        const geometry = { barrel: new THREE.CylinderGeometry(0.049, 0.063, 0.18, 12), lens: new THREE.SphereGeometry(0.037, 10, 6) };
        const displays = manifest.placement_mode ? [] : (manifest.placements || []);
        this.spots = displays.map((display) => {
            const basis = displayBasis(display);
            return basis ? displayLight(rooms, basis) : null;
        }).filter(Boolean);
        installFixtures(this.group, this.spots, geometry, gold, bulb);
        this.group.traverse((object) => {
            if (object.isMesh) object.raycast = () => {};
        });
        // Reuse a fixed budget of lights so dozens of displays never inflate the
        // shader light count. Every display has a fixture and receives a beam nearby.
        this.lights = Array.from({ length: Math.min(5, this.spots.length) }, () => {
            const spotlight = new THREE.SpotLight(0xffebd2, 0, 4.5, 0.65, 0.74, 2);
            this.group.add(spotlight, spotlight.target);
            return spotlight;
        });
        if (!this.spots.length) {
            geometry.barrel.dispose();
            geometry.lens.dispose();
        }
        this.owned = [gold, silver, crystal, bulb, ...apseMaterials, ...daylightMaterials];
        scene.add(this.group);
        this.lastPosition = new THREE.Vector3(Infinity, Infinity, Infinity);
    }

    update(position) {
        if (position.distanceToSquared(this.lastPosition) < 0.16) return;
        this.lastPosition.copy(position);
        const nearest = this.spots.slice().sort((left, right) => (
            left.source.distanceToSquared(position) - right.source.distanceToSquared(position)
        ));
        this.lights.forEach((light, index) => {
            const spot = nearest[index];
            light.position.copy(spot.source);
            light.target.position.copy(spot.target);
            light.color.setHex(spot.color);
            light.intensity = 9;
        });
    }

    dispose() {
        this.scene.remove(this.group);
        if (this.scene.environment === this.reflections.texture) this.scene.environment = null;
        this.reflections.dispose();
        const geometries = new Set();
        this.group.traverse((object) => {
            if (object.isMesh) geometries.add(object.geometry);
            if (object.isInstancedMesh) object.dispose();
        });
        geometries.forEach((geometry) => geometry.dispose());
        this.owned.forEach((resource) => resource.dispose());
        this.replaced.forEach((texture) => texture.dispose());
        this.marble?.dispose();
    }
}

export async function loadMarble(config) {
    if (!config.transcoder_base_url) return null;
    const url = new URL('../finish/marble.jpg', new URL(config.transcoder_base_url, document.baseURI));
    try {
        const texture = await new THREE.TextureLoader().loadAsync(url.href);
        texture.colorSpace = THREE.SRGBColorSpace;
        texture.wrapS = texture.wrapT = THREE.RepeatWrapping;
        texture.anisotropy = 6;
        return texture;
    } catch {
        return null;
    }
}
