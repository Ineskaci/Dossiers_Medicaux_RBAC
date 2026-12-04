// Déploie RBACMedical et écrit ../config/blockchain.json (lu par PHP et par Ethers.js).
const fs = require("fs");
const path = require("path");
const hre = require("hardhat");

async function main() {
  const [deployer] = await hre.ethers.getSigners();
  const Factory = await hre.ethers.getContractFactory("RBACMedical");
  const contract = await Factory.deploy();
  await contract.waitForDeployment();

  const address = await contract.getAddress();
  const net = await hre.ethers.provider.getNetwork();
  const iface = Factory.interface;

  // Sélecteurs / topics pré-calculés : PHP n'a pas de keccak256 natif.
  const config = {
    rpcUrl: hre.network.config.url || "http://127.0.0.1:8545",
    chainId: Number(net.chainId),
    address,
    deployer: deployer.address,
    selectors: {
      getRole: iface.getFunction("getRole").selector,
      hasPermission: iface.getFunction("hasPermission").selector,
    },
    topics: {
      RoleAssigned: iface.getEvent("RoleAssigned").topicHash,
      RoleRevoked: iface.getEvent("RoleRevoked").topicHash,
    },
    abi: (await hre.artifacts.readArtifact("RBACMedical")).abi,
  };

  const out = path.join(__dirname, "..", "..", "config", "blockchain.json");
  fs.writeFileSync(out, JSON.stringify(config, null, 2));

  console.log("RBACMedical déployé à :", address);
  console.log("Administrateur (déployeur) :", deployer.address);
  console.log("Réseau : chainId", config.chainId, "-", config.rpcUrl);
  console.log("Configuration écrite dans :", out);
}

main().catch((e) => {
  console.error(e);
  process.exit(1);
});
