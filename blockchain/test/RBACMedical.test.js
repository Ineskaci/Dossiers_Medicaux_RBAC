const { expect } = require("chai");
const { ethers } = require("hardhat");

const Role = { Aucun: 0, Admin: 1, Medecin: 2, Secretaire: 3 };
const Perm = { Consulter: 0, Ajouter: 1, GererRoles: 2 };

describe("RBACMedical", () => {
  let c, admin, medecin, secretaire, intrus;

  beforeEach(async () => {
    [admin, medecin, secretaire, intrus] = await ethers.getSigners();
    c = await (await ethers.getContractFactory("RBACMedical")).deploy();
    await c.assignRole(medecin.address, Role.Medecin);
    await c.assignRole(secretaire.address, Role.Secretaire);
  });

  it("le déployeur est administrateur", async () => {
    expect(await c.getRole(admin.address)).to.equal(Role.Admin);
    expect(await c.adminCount()).to.equal(1);
  });

  it("matrice des droits par rôle", async () => {
    const attendu = {
      [admin.address]: [true, false, true],
      [medecin.address]: [true, true, false],
      [secretaire.address]: [true, false, false],
      [intrus.address]: [false, false, false],
    };
    for (const [addr, droits] of Object.entries(attendu)) {
      for (const p of Object.values(Perm)) {
        expect(await c.hasPermission(addr, p), `${addr} perm ${p}`).to.equal(droits[p]);
      }
    }
  });

  it("seul l'admin peut attribuer / révoquer", async () => {
    await expect(c.connect(medecin).assignRole(intrus.address, Role.Medecin))
      .to.be.revertedWithCustomError(c, "NotAdmin");
    await expect(c.connect(intrus).revokeRole(medecin.address))
      .to.be.revertedWithCustomError(c, "NotAdmin");
  });

  it("émet RoleAssigned avec l'ancien rôle (traçabilité)", async () => {
    await expect(c.assignRole(secretaire.address, Role.Medecin))
      .to.emit(c, "RoleAssigned")
      .withArgs(secretaire.address, Role.Medecin, Role.Secretaire, admin.address, (t) => t > 0n);
    expect(await c.getRole(secretaire.address)).to.equal(Role.Medecin);
  });

  it("émet RoleRevoked et retire tous les droits", async () => {
    await expect(c.revokeRole(medecin.address))
      .to.emit(c, "RoleRevoked")
      .withArgs(medecin.address, Role.Medecin, admin.address, (t) => t > 0n);
    expect(await c.getRole(medecin.address)).to.equal(Role.Aucun);
    expect(await c.hasPermission(medecin.address, Perm.Consulter)).to.equal(false);
  });

  it("rejette les entrées invalides", async () => {
    await expect(c.assignRole(ethers.ZeroAddress, Role.Medecin)).to.be.revertedWithCustomError(c, "InvalidAddress");
    await expect(c.assignRole(intrus.address, Role.Aucun)).to.be.revertedWithCustomError(c, "InvalidRole");
    await expect(c.revokeRole(intrus.address)).to.be.revertedWithCustomError(c, "NoRoleToRevoke");
  });

  it("protège le dernier administrateur", async () => {
    await expect(c.revokeRole(admin.address)).to.be.revertedWithCustomError(c, "LastAdmin");
    await expect(c.assignRole(admin.address, Role.Medecin)).to.be.revertedWithCustomError(c, "LastAdmin");
    // avec un 2e admin, la rétrogradation devient possible
    await c.assignRole(medecin.address, Role.Admin);
    expect(await c.adminCount()).to.equal(2);
    await c.revokeRole(admin.address);
    expect(await c.adminCount()).to.equal(1);
  });
});
