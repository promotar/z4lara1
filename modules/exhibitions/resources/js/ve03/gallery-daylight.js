import * as THREE from 'three';

function skyDome(group, center) {
    const material = new THREE.ShaderMaterial({
        side: THREE.BackSide,
        depthWrite: false,
        vertexShader: `
            varying vec3 direction;
            void main() {
                direction = position;
                gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0);
            }
        `,
        fragmentShader: `
            varying vec3 direction;
            float seed(vec2 p) { return fract(sin(dot(p,vec2(127.1,311.7)))*43758.5453); }
            float grain(vec2 p) {
                vec2 cell=floor(p), uv=fract(p);
                vec2 t=uv*uv*(3.0-2.0*uv);
                return mix(mix(seed(cell),seed(cell+vec2(1,0)),t.x),
                    mix(seed(cell+vec2(0,1)),seed(cell+vec2(1,1)),t.x),t.y);
            }
            void main() {
                vec3 ray = normalize(direction);
                float height = max(0.0,ray.y);
                vec3 air = mix(vec3(0.80,0.88,0.94),vec3(0.20,0.48,0.76),smoothstep(0.0,0.82,height));
                vec2 sky = ray.xz / (height + 0.22) * 3.7;
                float vapor = grain(sky)*0.56+grain(sky*2.07)*0.27+grain(sky*4.18)*0.17;
                float cloud = smoothstep(0.52,0.78,vapor)*smoothstep(0.025,0.22,height);
                air = mix(air,vec3(0.96,0.96,0.94),cloud*0.79);
                float landscape = 0.026 + 0.027*grain(ray.xz*6.0) + 0.017*grain(ray.xz*15.0);
                air = mix(vec3(0.35,0.47,0.43),air,smoothstep(landscape-0.01,landscape+0.018,ray.y));
                gl_FragColor = vec4(air,1.0);
                #include <tonemapping_fragment>
                #include <colorspace_fragment>
            }
        `,
    });
    const sky = new THREE.Mesh(new THREE.SphereGeometry(178, 36, 20), material);
    sky.name = 'VE03_DAYLIGHT_HORIZON';
    sky.position.copy(center);
    sky.renderOrder = -100;
    group.add(sky);
    return material;
}

function placeBox(group, material, name, x, y, z, width, height, depth) {
    const box = new THREE.Mesh(new THREE.BoxGeometry(width, height, depth), material);
    box.name = name;
    box.position.set(x, y, z);
    group.add(box);
}

function trimCeiling(group, box, gold, cove) {
    const size = box.getSize(new THREE.Vector3());
    const center = box.getCenter(new THREE.Vector3());
    const inset = Math.min(0.44, Math.min(size.x, size.z) * 0.08);
    const x = size.x / 2 - inset;
    const z = size.z / 2 - inset;
    if (Math.min(x, z) < 0.6) return;
    const y = box.min.y - 0.035;
    for (const sign of [-1, 1]) {
        placeBox(group, gold, 'VE03_CEILING_TRIM', center.x, y, center.z + sign * z, x * 2, 0.054, 0.055);
        placeBox(group, gold, 'VE03_CEILING_TRIM', center.x + sign * x, y, center.z, 0.055, 0.054, z * 2);
        placeBox(group, cove, 'VE03_CEILING_COVE', center.x, y - 0.006, center.z + sign * (z - 0.075), x * 2 - 0.16, 0.018, 0.022);
        placeBox(group, cove, 'VE03_CEILING_COVE', center.x + sign * (x - 0.075), y - 0.006, center.z, 0.022, 0.018, z * 2 - 0.16);
    }
}

function glazePergola(group, ribs, glass, metal) {
    ribs.sort((a, b) => a.min.z - b.min.z);
    for (let index = 1; index < ribs.length; index++) {
        const left = ribs[index - 1];
        const right = ribs[index];
        const low = Math.max(left.min.x, right.min.x);
        const high = Math.min(left.max.x, right.max.x);
        const depth = right.min.z - left.max.z;
        const y = Math.max(left.max.y, right.max.y) + 0.012;
        const z = (left.max.z + right.min.z) / 2;
        if (depth < 0.12 || depth > 4 || high - low < 2) continue;
        placeBox(group, glass, 'VE03_PERGOLA_GLAZING', (low + high) / 2, y, z, high - low, 0.018, depth);
        for (const ratio of [0, 0.33, 0.67, 1]) {
            placeBox(group, metal, 'VE03_PERGOLA_GLAZING_RAIL', low + (high - low) * ratio, y - 0.01, z, 0.041, 0.042, depth);
        }
    }
}

function plantCourtyardEdge(group, bounds) {
    const leaves = new THREE.MeshStandardMaterial({ color: 0x536847, roughness: 0.94 });
    const bark = new THREE.MeshStandardMaterial({ color: 0x756553, roughness: 0.94 });
    const foliage = new THREE.InstancedMesh(new THREE.IcosahedronGeometry(1, 2), leaves, 27);
    const trunks = new THREE.InstancedMesh(new THREE.CylinderGeometry(0.07, 0.11, 1, 7), bark, 9);
    const instance = new THREE.Object3D();
    const center = bounds.getCenter(new THREE.Vector3());
    const span = bounds.max.x - bounds.min.x;
    const south = bounds.max.z + 6.2;
    const ground = bounds.min.y - 0.34;
    for (let index = 0; index < 9; index++) {
        const x = center.x + span * (index / 8 - 0.5);
        const z = south + 2.1 * Math.sin(index * 1.77);
        const height = 2.4 + 0.62 * Math.sin(index * 2.31);
        instance.position.set(x, ground + height * 0.37, z);
        instance.scale.set(1, height * 0.74, 1);
        instance.updateMatrix();
        trunks.setMatrixAt(index, instance.matrix);
        for (let crown = 0; crown < 3; crown++) {
            const angle = crown * Math.PI * 2 / 3 + index;
            instance.position.set(x + Math.cos(angle) * 0.52, ground + height * (0.73 + crown * 0.12), z + Math.sin(angle) * 0.44);
            instance.scale.set(0.68 + 0.1 * crown, height * 0.38, 0.65);
            instance.rotation.y = angle;
            instance.updateMatrix();
            foliage.setMatrixAt(index * 3 + crown, instance.matrix);
        }
    }
    group.add(trunks, foliage);
    return [leaves, bark];
}

export function installGalleryDaylight(group, environment, rooms) {
    if (!rooms.length) return [];
    const overall = new THREE.Box3();
    rooms.forEach(({ box }) => overall.union(box));
    const center = overall.getCenter(new THREE.Vector3());
    const ceiling = [];
    const ribs = [];
    let authoredSky = false;
    environment.traverse((object) => {
        if (!object.isMesh || !object.visible) return;
        if (/^NODE_SKY$|daylight.sky|sky.dome|skybox/i.test(object.name)) authoredSky = true;
        if (/pergola[_ -]rib/i.test(object.name)) ribs.push(new THREE.Box3().setFromObject(object));
        if (!/(?:^|[_ -])ceil(?:ing)?$|(?:^|[_ -])roof$/i.test(object.name)) return;
        const box = new THREE.Box3().setFromObject(object);
        const size = box.getSize(new THREE.Vector3());
        if (size.x >= 2.6 && size.z >= 2.6 && size.y <= 0.75) ceiling.push(box);
    });

    const gold = new THREE.MeshStandardMaterial({ color: 0xc39a59, metalness: 0.81, roughness: 0.30 });
    const cove = new THREE.MeshStandardMaterial({ color: 0xfff0db, emissive: 0xffe7bf, emissiveIntensity: 0.70, roughness: 0.52 });
    const glass = new THREE.MeshStandardMaterial({ color: 0xd9edf5, transparent: true, opacity: 0.19,
        metalness: 0.12, roughness: 0.19, depthWrite: false, envMapIntensity: 0.55 });
    const materials = [gold, cove, glass];
    ceiling.forEach((box) => trimCeiling(group, box, gold, cove));
    if (ribs.length >= 2) glazePergola(group, ribs, glass, gold);

    if (!authoredSky) {
        materials.push(skyDome(group, center));
        const ground = new THREE.MeshStandardMaterial({ color: 0x879271, roughness: 0.98 });
        const size = overall.getSize(new THREE.Vector3());
        const outside = new THREE.Mesh(new THREE.PlaneGeometry(size.x + 180, size.z + 180), ground);
        outside.name = 'VE03_LANDSCAPED_SURROUND';
        outside.rotation.x = -Math.PI / 2;
        outside.position.set(center.x, overall.min.y - 0.34, center.z);
        group.add(outside);
        materials.push(ground);
        if (ribs.length || rooms.some(({ code }) => /courtyard|royal.court|terrace/i.test(code))) {
            materials.push(...plantCourtyardEdge(group, overall));
        }
    }
    return materials;
}
