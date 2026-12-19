import { PACKAGE_NAME as sharedTypesPackage } from "@werp/shared-types";
import "./App.css";

function App() {
  return (
    <main>
      <h1>WERP</h1>
      <p>Sistema de gestão de fluxo de soldagem — monorepo em construção.</p>
      <p>
        Pacote interno carregado: <code>{sharedTypesPackage}</code>
      </p>
    </main>
  );
}

export default App;
