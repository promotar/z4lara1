import { Box3, BufferAttribute, Raycaster, Vector3 } from 'three';
import { displayBasis } from './gallery-display-layout.js';

const columnName = /column|pillar|post|colonnade/i;
const keepName = /pilaster|wall|arch|door|gate|support|structur|load.bearing|preserve/i;
const pointNames = (mesh) => [mesh.name, ...(Array.isArray(mesh.material) ? mesh.material : [mesh.material])
    .map((material) => material?.name || '')].join(' ');

function axisInterior(box, room) {
    const edge = 0.40;
    return box.min.x > room.min.x + edge && box.max.x < room.max.x - edge
        && box.min.z > room.min.z + edge && box.max.z < room.max.z - edge;
}

function looksLikeColumn(box, rooms) {
    const size = box.getSize(new Vector3());
    if (size.y < 2.1 || size.x > 0.92 || size.z > 0.92 || Math.min(size.x, size.z) < 0.065
        || size.y < Math.max(size.x, size.z) * 3.0) return false;
    return rooms.some((room) => (Math.abs(box.min.y - room.min.y) < 0.30)
        && box.max.y <= room.max.y + 0.15 && axisInterior(box, room));
}

function columnBounds(mesh, rooms) {
    const bounds = new Box3().setFromObject(mesh);
    if (looksLikeColumn(bounds, rooms)) return [bounds];
    const positions = mesh.geometry.getAttribute('position');
    const index = mesh.geometry.index;
    if (!positions || positions.count > 85000) return [];
    // UV seams and material boundaries duplicate vertices in many glTF exports.
    // Weld by position for component detection, without changing render vertices.
    const parents = new Int32Array(positions.count).map((_, i) => i);
    const find = (vertex) => {
        while (vertex !== parents[vertex]) {
            parents[vertex] = parents[parents[vertex]];
            vertex = parents[vertex];
        }
        return vertex;
    };
    const welds = new Map();
    const point = new Vector3();
    for (let i = 0; i < positions.count; i++) {
        point.fromBufferAttribute(positions, i);
        const key = [point.x, point.y, point.z].map((v) => Math.round(v * 2000)).join('/');
        const previous = welds.get(key);
        if (previous === undefined) welds.set(key, i);
        else parents[i] = previous;
    }
    for (let offset = 0; offset + 2 < (index?.count ?? positions.count); offset += 3) {
        const a = find(index ? index.getX(offset) : offset);
        parents[find(index ? index.getX(offset + 1) : offset + 1)] = a;
        parents[find(index ? index.getX(offset + 2) : offset + 2)] = a;
    }
    const components = new Map();
    for (let i = 0; i < positions.count; i++) {
        const id = find(i);
        if (!components.has(id)) components.set(id, new Box3());
        components.get(id).expandByPoint(point.fromBufferAttribute(positions, i).applyMatrix4(mesh.matrixWorld));
    }
    return [...components.values()].filter((box) => looksLikeColumn(box, rooms));
}

function stripColumnTriangles(mesh, bounds, collision, rooms) {
    const geometry = mesh.geometry;
    if (!bounds.length || !geometry?.getAttribute('position')) return;
    const positions = geometry.getAttribute('position');
    const source = geometry.index;
    const count = source?.count ?? positions.count;
    const kept = [];
    const groups = [];
    const sample = Array.from({ length: 3 }, () => new Vector3());
    const ids = [0, 0, 0];
    const sections = geometry.groups.length ? geometry.groups : [{ start: 0, count, materialIndex: 0 }];
    for (const section of sections) {
        const start = kept.length;
        for (let offset = section.start; offset + 2 < Math.min(count, section.start + section.count); offset += 3) {
            for (let corner = 0; corner < 3; corner++) {
                ids[corner] = source ? source.getX(offset + corner) : offset + corner;
                sample[corner].fromBufferAttribute(positions, ids[corner]).applyMatrix4(mesh.matrixWorld);
            }
            const atRoomSurface = collision && rooms.some((room) => [room.min.y, room.max.y]
                .some((height) => sample.every((point) => Math.abs(point.y - height) < 0.055)));
            if (!atRoomSurface && bounds.some((box) => sample.every((point) => box.containsPoint(point)))) continue;
            kept.push(...ids);
        }
        if (geometry.groups.length && kept.length > start) {
            groups.push({ start, count: kept.length - start, materialIndex: section.materialIndex });
        }
    }
    if (kept.length === count) return;
    if (!kept.length) {
        mesh.visible = false;
        if (collision) mesh.userData.ve03RemovedColumn = true;
        return;
    }
    const replacement = geometry.clone();
    const IndexArray = positions.count > 65535 ? Uint32Array : Uint16Array;
    replacement.setIndex(new BufferAttribute(new IndexArray(kept), 1));
    replacement.clearGroups();
    groups.forEach((group) => replacement.addGroup(group.start, group.count, group.materialIndex));
    mesh.geometry = replacement;
}

function blocksDisplay(box, displays) {
    const center = box.getCenter(new Vector3());
    const half = box.getSize(new Vector3()).multiplyScalar(0.5);
    const extent = (axis) => Math.abs(axis.x) * half.x + Math.abs(axis.y) * half.y + Math.abs(axis.z) * half.z;
    return displays.some(({ center: artwork, forward, right, up, width, height }) => {
        const offset = center.clone().sub(artwork);
        const depth = offset.dot(forward);
        return depth + extent(forward) > 0.045 && depth - extent(forward) < 0.65
            && Math.abs(offset.dot(right)) < width / 2 + extent(right) + 0.05
            && Math.abs(offset.dot(up)) < height / 2 + extent(up);
    });
}

export function removeIslandColumns(environment, collision, rooms, displays = []) {
    const roomBoxes = rooms.flatMap(({ bounds }) => {
        if (bounds?.min?.length !== 3 || bounds?.max?.length !== 3
            || ![...bounds.min, ...bounds.max].every(Number.isFinite)) return [];
        return [new Box3(new Vector3(...bounds.min), new Vector3(...bounds.max))];
    });
    if (!roomBoxes.length) return 0;
    const candidates = [];
    const trims = [];
    const displayPlanes = displays.map(displayBasis).filter(Boolean);
    environment.traverse((mesh) => {
        if (!mesh.isMesh || !mesh.visible || mesh.isSkinnedMesh || mesh.isInstancedMesh || !mesh.geometry) return;
        const names = pointNames(mesh);
        if (mesh.userData?.preserveColumn === true || /pergola|structur|load.bearing|preserve|door|gate|arch/i.test(mesh.name)) return;
        if (/(?:capital|plinth|(?:column|pilaster|pillar)[_. -]?(?:cap|base))/i.test(names)) {
            trims.push(mesh);
            return;
        }
        if (/pilaster|column|pillar/i.test(mesh.name)) {
            const box = new Box3().setFromObject(mesh);
            const size = box.getSize(new Vector3());
            if (size.y > 2.0 && Math.max(size.x, size.z) < 1 && blocksDisplay(box, displayPlanes)) {
                candidates.push({ mesh, boxes: [box], againstWall: true });
                return;
            }
        }
        if (keepName.test(mesh.name) || /royal_column|light.pillar/i.test(mesh.name)) return;
        // Prefer authored column names. Imported, generically named meshes
        // sometimes combine the furnishings and columns in one primitive.
        if (!columnName.test(names) && !/^(mesh|node|object|group|geometry|scene|material|cube|cylinder|box|primitive)[_. -]?\d*\s*($|material)/i.test(names.trim())) return;
        const boxes = columnBounds(mesh, roomBoxes);
        if (boxes.length) candidates.push({ mesh, boxes });
    });
    const structural = [];
    collision.traverse((mesh) => { if (mesh.isMesh && mesh.geometry) structural.push(mesh); });
    const ray = new Raycaster();
    ray.far = 0.35;
    const center = new Vector3();
    const origin = new Vector3();
    const direction = new Vector3();
    const hits = [];
    function touchesPartition(bounds) {
        bounds.getCenter(center);
        for (const axis of ['x', 'z']) {
            for (const sign of [-1, 1]) {
                direction.set(0, 0, 0);
                direction[axis] = sign;
                origin.copy(center);
                origin[axis] = (sign < 0 ? bounds.min[axis] : bounds.max[axis]) + sign * 0.09;
                hits.length = 0;
                ray.set(origin, direction);
                if (ray.intersectObjects(structural, false, hits).length) return true;
            }
        }
        return false;
    }
    const removed = [];
    for (const { mesh, boxes, againstWall } of candidates) {
        const bounds = boxes.filter((box) => againstWall || !touchesPartition(box)).map((box) => box.clone().expandByScalar(0.035));
        stripColumnTriangles(mesh, bounds, false, roomBoxes);
        removed.push(...bounds);
    }
    const count = removed.length;
    if (count) {
        const shafts = removed.slice();
        const center = new Vector3();
        for (const mesh of trims) {
            if (!mesh.visible) continue;
            const trim = new Box3().setFromObject(mesh);
            trim.getCenter(center);
            if (trim.max.y - trim.min.y > 0.55 || !shafts.some((shaft) => (
                center.x >= shaft.min.x && center.x <= shaft.max.x
                && center.z >= shaft.min.z && center.z <= shaft.max.z
                && trim.min.x > shaft.min.x - 0.24 && trim.max.x < shaft.max.x + 0.24
                && trim.min.z > shaft.min.z - 0.24 && trim.max.z < shaft.max.z + 0.24
                && Math.min(Math.abs(center.y - shaft.min.y), Math.abs(center.y - shaft.max.y)) < 0.28
            ))) continue;
            mesh.visible = false;
            removed.push(trim.expandByScalar(0.035));
        }
        collision.traverse((mesh) => {
            if (!mesh.isMesh || !mesh.geometry) return;
            const names = mesh.name;
            if (/wall|door|arch|pergola|lintel|partition/i.test(names)) return;
            if (keepName.test(names) && !/collision|collider|pilaster/i.test(names)) return;
            const bounds = new Box3().setFromObject(mesh);
            if (removed.some((box) => box.containsBox(bounds)) && (looksLikeColumn(bounds, roomBoxes) || /pilaster|column|pillar|capital/i.test(names))) {
                mesh.userData.ve03RemovedColumn = true;
                return;
            }
            if (removed.some((box) => box.intersectsBox(bounds))) stripColumnTriangles(mesh, removed, true, roomBoxes);
        });
    }
    return count;
}
