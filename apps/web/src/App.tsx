import { PACKAGE_NAME as sharedTypesPackage } from "@werp/shared-types";
import { PACKAGE_NAME as dynamicSchemaPackage } from "@werp/dynamic-schema";
import "./App.css";

function App() {
  return (
    <main>
      <h1>WERP</h1>
      <p>Sistema de gestão de fluxo de soldagem — monorepo em construção.</p>
      <p>
        Pacotes internos carregados: <code>{sharedTypesPackage}</code>,{" "}
        <code>{dynamicSchemaPackage}</code>
      </p>
    </main>
  );
}

export default App;
