import { Quaternion, Vector3 } from 'three';

const forward = new Vector3(0, 0, 1);

// Authored SEAT_* nodes mark the seat center and face out from the chair.
// Aurora predates seat markers, so use its existing velvet bench surfaces.
export function findVisitorSeats(environment, spawn, floorAt, surfaceAt) {
    const candidates = [];
    environment.traverse((object) => {
        if (!/^SEAT_/i.test(object.name)) return;
        const point = object.getWorldPosition(new Vector3());
        const direction = forward.clone().applyQuaternion(object.getWorldQuaternion(new Quaternion()));
        candidates.push({ point, yaw: Math.atan2(direction.x, direction.z), front: 0.55 });
    });
    if (environment.getObjectByName('NODE_VELVET')) {
        for (const z of [-6.4, 6.4]) {
            for (const x of [-0.58, 0.58]) {
                candidates.push({ point: new Vector3(x, 0.56, z), yaw: z < 0 ? 0 : Math.PI, front: 0.54 });
            }
        }
    }

    return candidates.flatMap(({ point, yaw, front }) => {
        const surface = surfaceAt(point.x, point.y, point.z);
        if (surface === null || Math.abs(surface - point.y) > 0.04) return [];
        const dx = Math.sin(yaw);
        const dz = Math.cos(yaw);
        const x = point.x + dx * front;
        const z = point.z + dz * front;
        const y = floorAt(x, point.y - 0.5, z, true);
        const approach = { x: x + dx * 0.23, z: z + dz * 0.23 };
        approach.y = floorAt(approach.x, y ?? spawn.y, approach.z);
        if (y === null || approach.y === null || Math.abs(y - approach.y) > 0.06 || surface - y < 0.33 || surface - y > 0.64) return [];
        if ([0.33, 0.66].some((t) => floorAt(x + dx * 0.23 * t, y, z + dz * 0.23 * t, true) === null)) return [];
        return [{ x, y, z, yaw, height: surface, approach, occupant: null }];
    });
}
