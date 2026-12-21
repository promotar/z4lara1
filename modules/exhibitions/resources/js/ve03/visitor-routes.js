// Sample the published collision world so older halls can host visitors
// without authored routes. All points on a segment must share walkable floor.
function segmentIsWalkable(start, end, floorAt) {
    const steps = Math.ceil(Math.hypot(end.x - start.x, end.z - start.z) / 0.10);
    let previousY = start.y;
    for (let step = 1; step <= steps; step++) {
        const t = step / steps;
        const y = floorAt(start.x + (end.x - start.x) * t, previousY, start.z + (end.z - start.z) * t);
        if (y === null || Math.abs(y - previousY) > 0.2) return false;
        previousY = y;
    }
    return Math.abs(previousY - end.y) < 0.12;
}

function project(point, floorAt, defaultY) {
    if (point?.x == null || point.z == null) return null;
    const x = Number(point.x);
    const z = Number(point.z);
    const referenceY = Number(point.y ?? defaultY);
    if (![x, z, referenceY].every(Number.isFinite)) return null;
    const y = floorAt(x, referenceY, z);
    if (y === null) return null;
    return { x, y, z, gaze: point.gaze };
}

function roomRoute(room, floorAt, displays) {
    const { min, max } = room?.bounds || {};
    if (min?.length !== 3 || max?.length !== 3 || ![...min, ...max].every(Number.isFinite)) return null;
    const width = max[0] - min[0];
    const depth = max[2] - min[2];
    if (width < 1 || depth < 1) return null;

    const points = [];
    for (const z of [0.2, 0.4, 0.6, 0.8]) {
        for (const x of [0.2, 0.4, 0.6, 0.8]) {
            const point = project({ x: min[0] + x * width, z: min[2] + z * depth }, floorAt, min[1]);
            if (!point) continue;
            let nearestDistance = 4.5;
            for (const display of displays) {
                const gaze = display.transform?.position;
                if (gaze?.length !== 3 || !gaze.every(Number.isFinite) || Math.abs(gaze[1] - point.y - 1.5) > 1.2) continue;
                const distance = Math.hypot(gaze[0] - point.x, gaze[2] - point.z);
                if (distance < nearestDistance && distance > 1.2) {
                    nearestDistance = distance;
                    point.gaze = gaze;
                }
            }
            points.push(point);
        }
    }

    // Find long, clear loops first. Narrow aisles can use an out-and-back path.
    const edges = points.map(() => new Map());
    let longest = 0;
    let patrol = null;
    for (let left = 0; left < points.length; left++) {
        for (let right = left + 1; right < points.length; right++) {
            const start = points[left];
            const end = points[right];
            const length = Math.hypot(end.x - start.x, end.z - start.z);
            if (length < 0.8 || length > 10 || !segmentIsWalkable(start, end, floorAt)) continue;
            edges[left].set(right, length);
            if (length > longest) {
                longest = length;
                patrol = { points: [start, end], loop: false };
            }
        }
    }
    let perimeter = 0;
    let loop = null;
    for (let a = 0; a < points.length; a++) {
        for (const [b, ab] of edges[a]) {
            for (const [c, bc] of edges[b]) {
                const ac = edges[a].get(c);
                if (!ac || ab + bc + ac <= perimeter) continue;
                const [start, middle, end] = [points[a], points[b], points[c]];
                const area = (middle.x - start.x) * (end.z - start.z)
                    - (middle.z - start.z) * (end.x - start.x);
                if (Math.abs(area) < 1) continue;
                loop = { points: [start, middle, end], loop: true };
                perimeter = ab + bc + ac;
            }
        }
    }
    return loop || patrol;
}

function authoredRoutes(points, floorAt) {
    if (points.length < 2) return [];
    const blocked = points.map((start, index) => {
        const end = points[(index + 1) % points.length];
        return !start || !end || !segmentIsWalkable(start, end, floorAt);
    });
    const firstGap = blocked.indexOf(true);
    if (firstGap === -1) return [{ points, loop: true }];

    const routes = [];
    let run = [];
    for (let step = 1; step <= points.length; step++) {
        const index = (firstGap + step) % points.length;
        if (points[index]) run.push(points[index]);
        if (blocked[index]) {
            if (run.length > 1) routes.push({ points: run, loop: false });
            run = [];
        }
    }
    return routes;
}

export function buildVisitorRoutes(manifest, floorAt, spawn) {
    const authored = Array.isArray(manifest.visitor_route) ? manifest.visitor_route : [];
    const routes = authoredRoutes(authored.map((point) => project(point, floorAt, spawn.y)), floorAt);
    const roomRoutes = [];
    for (const room of manifest.rooms || []) {
        const { min, max } = room.bounds || {};
        const routeIndex = routes.findIndex(({ points }) => points.some((point) => (
            min && max && point.x >= min[0] && point.x <= max[0]
                && point.y >= min[1] - 0.1 && point.y <= max[1] && point.z >= min[2] && point.z <= max[2]
        )));
        if (routeIndex >= 0) {
            roomRoutes.push(...routes.splice(routeIndex, 1));
        } else {
            const generated = roomRoute(room, floorAt, manifest.placements || []);
            if (generated) roomRoutes.push(generated);
        }
    }
    return roomRoutes.concat(routes);
}

function shortestPaths(points, edges, start) {
    const previous = new Map();
    const distances = new Map([[start, 0]]);
    const pending = new Set([start]);
    while (pending.size) {
        let current;
        for (const candidate of pending) {
            if (current === undefined || distances.get(candidate) < distances.get(current)) current = candidate;
        }
        pending.delete(current);
        for (const next of edges[current]) {
            const distance = distances.get(current) + Math.hypot(points[current].x - points[next].x, points[current].z - points[next].z);
            if (distance >= (distances.get(next) ?? Infinity)) continue;
            distances.set(next, distance);
            previous.set(next, current);
            pending.add(next);
        }
    }
    return { previous, distances };
}

export function connectVisitorRoutes(manifest, floorAt, spawn, seats) {
    const routes = buildVisitorRoutes(manifest, floorAt, spawn);
    if (!routes.length) return routes;

    const points = [];
    const add = (point) => {
        const existing = points.findIndex((other) => Math.hypot(other.x - point.x, other.z - point.z) < 0.07
            && Math.abs(other.y - point.y) < 0.2);
        if (existing >= 0) return existing;
        points.push(point);
        return points.length - 1;
    };
    const anchors = [...new Set(routes.flatMap(({ points: route }) => route.map(add)))];
    if (anchors.length < 2) return routes;

    for (const seat of seats) {
        const previous = anchors.reduce((nearest, index) => (
            Math.hypot(points[index].x - seat.x, points[index].z - seat.z)
                < Math.hypot(points[nearest].x - seat.x, points[nearest].z - seat.z) ? index : nearest
        ));
        const index = add({ ...seat.approach, seat });
        if (!anchors.includes(index)) anchors.splice(anchors.indexOf(previous) + 1, 0, index);
    }

    for (const room of manifest.rooms || []) {
        const { min, max } = room.bounds || {};
        if (min?.length !== 3 || max?.length !== 3 || ![...min, ...max].every(Number.isFinite)) continue;
        const columns = Math.min(24, Math.max(1, Math.ceil((max[0] - min[0]) / 1.35)));
        const rows = Math.min(24, Math.max(1, Math.ceil((max[2] - min[2]) / 1.35)));
        for (let row = 0; row <= rows; row++) {
            for (let column = 0; column <= columns; column++) {
                const x = min[0] + (max[0] - min[0]) * column / columns;
                const z = min[2] + (max[2] - min[2]) * row / rows;
                const point = project({ x, z }, floorAt, min[1]);
                if (point) add(point);
            }
        }
    }

    const edges = points.map(() => []);
    const nearby = new Map();
    const reach = 3.35;
    for (let index = 0; index < points.length; index++) {
        const point = points[index];
        const column = Math.floor(point.x / reach);
        const row = Math.floor(point.z / reach);
        for (let dz = -1; dz <= 1; dz++) {
            for (let dx = -1; dx <= 1; dx++) {
                for (const candidate of nearby.get([column + dx, row + dz].join(',')) || []) {
                    const other = points[candidate];
                    const length = Math.hypot(point.x - other.x, point.z - other.z);
                    if (length < 0.07 || length > reach || Math.abs(point.y - other.y) > 1
                        || !segmentIsWalkable(point, other, floorAt)) continue;
                    edges[index].push(candidate);
                    edges[candidate].push(index);
                }
            }
        }
        const key = [column, row].join(',');
        if (!nearby.has(key)) nearby.set(key, []);
        nearby.get(key).push(index);
    }

    // Keep long verified authored segments between the denser doorway samples.
    for (const route of routes) {
        for (let index = 0; index < route.points.length - Number(!route.loop); index++) {
            const from = add(route.points[index]);
            const to = add(route.points[(index + 1) % route.points.length]);
            if (from === to || edges[from].includes(to)) continue;
            edges[from].push(to);
            edges[to].push(from);
        }
    }

    const remaining = new Set(anchors);
    const tours = [];
    while (remaining.size) {
        const start = remaining.values().next().value;
        let from = start;
        let paths = shortestPaths(points, edges, from);
        const reachable = anchors.filter((index) => remaining.has(index) && paths.distances.has(index));
        for (const index of reachable) remaining.delete(index);
        if (reachable.length < 2) continue;
        const tour = [points[start]];
        for (const destination of reachable.slice(1).concat(start)) {
            const leg = [];
            for (let current = destination; current !== from; current = paths.previous.get(current)) leg.push(current);
            leg.reverse();
            let current = points[from];
            while (leg.length) {
                let stop = 0;
                for (let index = Math.min(leg.length - 1, 4); index > 0; index--) {
                    const point = points[leg[index]];
                    if (segmentIsWalkable(current, point, floorAt)) {
                        stop = index;
                        break;
                    }
                }
                const index = leg[stop];
                leg.splice(0, stop + 1);
                current = points[index];
                tour.push(index === destination ? current : { x: current.x, y: current.y, z: current.z });
            }
            from = destination;
            if (from !== start) paths = shortestPaths(points, edges, from);
        }
        tour.pop(); // Last leg returns to the first waypoint through the loop edge.
        tours.push({ points: tour, loop: true });
    }
    return tours.length ? tours : routes;
}
