import { Quaternion, Vector3 } from 'three';

function aimBone(bone, from, to) {
    const parentRotation = bone.parent.getWorldQuaternion(new Quaternion());
    const inverse = parentRotation.clone().invert();
    const rotation = new Quaternion().setFromUnitVectors(
        from.normalize().applyQuaternion(inverse),
        to.normalize().applyQuaternion(inverse),
    );
    bone.quaternion.premultiply(rotation);
}

export class SeatedPose {
    constructor(character) {
        this.pelvis = character.getObjectByName('pelvis');
        this.legs = ['l', 'r'].map((side) => ({
            thigh: character.getObjectByName('thigh_' + side),
            calf: character.getObjectByName('calf_' + side),
            foot: character.getObjectByName('foot_' + side),
        })).filter(({ thigh, calf, foot }) => thigh && calf && foot);
        this.original = [];
    }

    restore() {
        for (const [target, value] of this.original) target.copy(value);
        this.original.length = 0;
    }

    fit(height, amount) {
        if (!this.pelvis || this.legs.length !== 2 || amount <= 0) return;
        const hips = this.pelvis.getWorldPosition(new Vector3());
        const lift = Math.max(-0.14, Math.min(0.14, height + 0.105 - hips.y)) * amount;
        const legs = this.legs.map(({ thigh, calf, foot }) => ({
            thigh, calf, foot,
            hip: thigh.getWorldPosition(new Vector3()),
            knee: calf.getWorldPosition(new Vector3()),
            ankle: foot.getWorldPosition(new Vector3()),
        }));

        this.original.push([this.pelvis.position, this.pelvis.position.clone()]);
        this.pelvis.position.copy(this.pelvis.parent.worldToLocal(hips.add(new Vector3(0, lift, 0))));
        for (const { thigh, calf, ankle, hip, knee } of legs) {
            this.original.push([thigh.quaternion, thigh.quaternion.clone()], [calf.quaternion, calf.quaternion.clone()]);
            const raised = thigh.getWorldPosition(new Vector3());
            const first = knee.clone().sub(hip);
            const second = ankle.clone().sub(knee);
            const upper = first.length();
            const lower = second.length();
            const delta = ankle.clone().sub(raised);
            const distance = Math.min(delta.length(), upper + lower - 0.001);
            const axis = delta.normalize();
            const along = (upper * upper - lower * lower + distance * distance) / (2 * distance);
            const bend = Math.sqrt(Math.max(0, upper * upper - along * along));
            const kneeSide = first.clone().addScaledVector(axis, -first.dot(axis)).normalize();
            const newUpper = axis.clone().multiplyScalar(along).addScaledVector(kneeSide, bend);
            const newLower = ankle.clone().sub(raised).sub(newUpper);
            const calfDirection = second.applyQuaternion(new Quaternion().setFromUnitVectors(
                first.clone().normalize(), newUpper.clone().normalize(),
            ));
            aimBone(thigh, first, newUpper);
            aimBone(calf, calfDirection, newLower);
        }
    }
}
